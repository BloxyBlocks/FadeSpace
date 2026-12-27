<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Scheduling\ServiceDuration;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use DateTimeZone;

/**
 * Reprogramación por el cliente o el personal (RF-13, RN-16).
 *
 * La cita conserva su identificador y referencia; solo cambia de franja bajo
 * el mismo *lock* de la silla que la confirmación.
 */
final readonly class RescheduleAppointment
{
    public function __construct(
        private TenantStore $tenants,
        private AppointmentStore $appointments,
        private ResolveBookableSlot $slots,
        private TransactionManager $transactions,
        private BookingEventPublisher $events,
        private AuditRecorder $audit,
        private Clock $clock,
    ) {
    }

    public function reschedule(RescheduleAppointmentInput $input): AppointmentRecord
    {
        $tenant = $this->tenants->findById($input->tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $current = $this->requireAppointment($input);

        if ($current->start->getTimestamp() === $input->start->getTimestamp()) {
            return $current;
        }

        $durations = $this->durations($current);
        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDate = $input->start->setTimezone($timezone)->format('Y-m-d');
        $now = $this->clock->now();

        if ($input->customerId !== null) {
            $deadline = $current->start->modify(
                sprintf('-%d minutes', $tenant->settings->cancelWindowMinutes),
            );

            if ($now > $deadline) {
                throw new DomainException(
                    'CANCELLATION_WINDOW_CLOSED',
                    'La ventana para reprogramar ya cerró. Contacta a la barbería.',
                    409,
                );
            }
        }

        $appointment = $this->transactions->transactional(function () use (
            $input,
            $current,
            $durations,
            $localDate,
        ): AppointmentRecord {
            $this->appointments->lockBarber($current->barberId);

            $range = $this->slots->forBarber(
                $input->tenantId,
                $current->barberId,
                $durations,
                $input->start,
                exceptAppointmentId: $current->id,
            );

            if ($this->appointments->overlaps($current->barberId, $range, $current->id)) {
                throw new DomainException(
                    'SLOT_TAKEN',
                    'La franja ya no está disponible. Elige otra.',
                    409,
                );
            }

            $rescheduled = $this->appointments->reschedule(
                $current->id,
                $localDate,
                $range->start,
                $range->end,
            );

            $this->audit->record(
                $input->tenantId,
                'appointment.rescheduled',
                actorId: $input->actorId,
                entityType: 'appointment',
                entityId: $rescheduled->id,
                before: [
                    'scheduled_date' => $current->scheduledDate,
                    'scheduled_start' => $current->start->format(DATE_ATOM),
                ],
                after: [
                    'scheduled_date' => $rescheduled->scheduledDate,
                    'scheduled_start' => $rescheduled->start->format(DATE_ATOM),
                    'scheduled_end' => $rescheduled->end->format(DATE_ATOM),
                ],
            );

            return $rescheduled;
        });

        $this->events->appointmentRescheduled($appointment);

        return $appointment;
    }

    private function requireAppointment(RescheduleAppointmentInput $input): AppointmentRecord
    {
        $appointment = $input->customerId === null
            ? $this->appointments->findById($input->appointmentId)
            : $this->appointments->findForCustomer($input->customerId, $input->appointmentId);

        if ($appointment === null) {
            throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
        }

        if (! $appointment->status->occupiesAgenda()) {
            throw new DomainException(
                'INVALID_STATUS_TRANSITION',
                'Solo se puede reprogramar una cita pendiente o confirmada.',
                409,
            );
        }

        return $appointment;
    }

    /**
     * @return list<ServiceDuration>
     */
    private function durations(AppointmentRecord $appointment): array
    {
        $durations = [];

        foreach ($appointment->services as $service) {
            $durations[] = new ServiceDuration($service->durationMinutes, $service->bufferMinutes);
        }

        if ($durations === []) {
            $durations[] = new ServiceDuration(
                max(1, intdiv($appointment->end->getTimestamp() - $appointment->start->getTimestamp(), 60)),
                $appointment->bufferMinutes,
            );
        }

        return $durations;
    }
}
