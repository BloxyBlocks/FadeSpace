<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use DateTimeZone;

/**
 * Confirmación de una cita bajo *Pessimistic Locking* (RF-11, RN-12, RN-13,
 * RN-15, ESC-01).
 *
 * El *hold* es solo una mejora de experiencia: la autoridad final es la
 * revalidación dentro de la transacción, después de bloquear la silla.
 */
final readonly class ConfirmAppointment
{
    public function __construct(
        private TenantStore $tenants,
        private BookingServiceResolver $resolver,
        private ResolveBookableSlot $slots,
        private AppointmentStore $appointments,
        private SlotHoldStore $holds,
        private TransactionManager $transactions,
        private BookingEventPublisher $events,
        private AuditRecorder $audit,
        private Clock $clock,
    ) {
    }

    public function confirm(ConfirmAppointmentInput $input): AppointmentRecord
    {
        $key = $this->assertIdempotencyKey($input->idempotencyKey);

        $existing = $this->appointments->findByIdempotencyKey($key);

        if ($existing !== null) {
            return $existing;
        }

        $tenant = $this->tenants->findById($input->tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $booking = $this->resolver->resolve($input->serviceIds);
        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDate = $input->start->setTimezone($timezone)->format('Y-m-d');
        $hold = $this->validateHold($input);

        $appointment = $this->transactions->transactional(function () use (
            $input,
            $key,
            $booking,
            $localDate,
            $hold,
        ): AppointmentRecord {
            // El lock de la silla debe ser la primera lectura de la transacción:
            // si se hace un SELECT normal antes, InnoDB REPEATABLE READ fija el
            // snapshot y la revalidación posterior no ve las citas confirmadas
            // por transacciones que esperaban el mismo lock (carrera ESC-04).
            $this->appointments->lockBarber($input->barberId);

            $existing = $this->appointments->findByIdempotencyKey($key);

            if ($existing !== null) {
                return $existing;
            }

            $range = $this->slots->forBarber(
                $input->tenantId,
                $input->barberId,
                $booking->durations,
                $input->start,
                excludeHoldId: $hold?->id,
            );

            if ($this->appointments->overlaps($input->barberId, $range)) {
                throw $this->slotTaken();
            }

            $appointment = $this->appointments->create(new AppointmentDraft(
                bookingReference: $this->nextBookingReference(),
                barberId: $input->barberId,
                customerId: $input->customerId,
                status: AppointmentStatus::Confirmed,
                scheduledDate: $localDate,
                start: $range->start,
                end: $range->end,
                bufferMinutes: $booking->bufferMinutes,
                totalPrice: $booking->totalPrice,
                source: $input->source,
                idempotencyKey: $key,
                isWalkIn: $input->isWalkIn,
                services: $this->serviceDrafts($booking),
            ));

            $this->audit->record(
                $input->tenantId,
                'appointment.confirmed',
                actorId: $input->actorId,
                entityType: 'appointment',
                entityId: $appointment->id,
                after: [
                    'booking_reference' => $appointment->bookingReference,
                    'barber_id' => $appointment->barberId,
                    'customer_id' => $appointment->customerId,
                    'scheduled_start' => $appointment->start->format(DATE_ATOM),
                    'scheduled_end' => $appointment->end->format(DATE_ATOM),
                    'total_price' => $appointment->totalPrice,
                    'source' => $appointment->source->value,
                ],
            );

            return $appointment;
        });

        if ($hold !== null) {
            $this->holds->release($hold->id);
        }

        // Los consumidores se notifican una vez confirmada la transacción.
        $this->events->appointmentConfirmed($appointment);

        return $appointment;
    }

    private function validateHold(ConfirmAppointmentInput $input): ?SlotHold
    {
        if ($input->holdId === null || trim($input->holdId) === '') {
            return null;
        }

        $hold = $this->holds->find($input->holdId);

        if ($hold === null || $hold->expiresAt <= $this->clock->now()) {
            throw new DomainException(
                'HOLD_EXPIRED',
                'La reserva provisional venció. Elige la franja de nuevo.',
                409,
            );
        }

        if ($hold->barberId !== $input->barberId
            || $hold->range->start->getTimestamp() !== $input->start->getTimestamp()) {
            throw new DomainException(
                'HOLD_MISMATCH',
                'La reserva provisional no corresponde a la franja solicitada.',
                409,
            );
        }

        return $hold;
    }

    private function assertIdempotencyKey(string $key): string
    {
        $normalized = trim($key);

        if ($normalized === '' || mb_strlen($normalized) > 64) {
            throw new DomainException(
                'IDEMPOTENCY_KEY_REQUIRED',
                'La cabecera Idempotency-Key es obligatoria y no puede superar 64 caracteres.',
                422,
            );
        }

        return $normalized;
    }

    private function nextBookingReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $reference = '';

            for ($index = 0; $index < 8; $index++) {
                $reference .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            if (! $this->appointments->bookingReferenceExists($reference)) {
                return $reference;
            }
        }

        throw new DomainException(
            'BOOKING_REFERENCE_EXHAUSTED',
            'No pudimos generar la referencia de la cita. Intenta de nuevo.',
            503,
        );
    }

    /**
     * @return list<AppointmentServiceDraft>
     */
    private function serviceDrafts(ResolvedBooking $booking): array
    {
        $drafts = [];

        foreach ($booking->services as $position => $service) {
            $drafts[] = new AppointmentServiceDraft(
                serviceId: $service->id,
                serviceName: $service->name,
                price: $service->price,
                durationMinutes: $service->durationMinutes,
                bufferMinutes: $service->bufferMinutes,
                position: $position + 1,
            );
        }

        return $drafts;
    }

    private function slotTaken(): DomainException
    {
        return new DomainException(
            'SLOT_TAKEN',
            'La franja ya no está disponible. Elige otra.',
            409,
        );
    }
}
