<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Scheduling\AppointmentStateMachine;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;

/**
 * Marcado manual de `no_show` por barbero o administrador (RF-16, RN-20).
 */
final readonly class MarkNoShow
{
    public function __construct(
        private TenantStore $tenants,
        private AppointmentStore $appointments,
        private AppointmentStateMachine $stateMachine,
        private TransactionManager $transactions,
        private BookingEventPublisher $events,
        private AuditRecorder $audit,
        private Clock $clock,
    ) {
    }

    public function mark(MarkNoShowInput $input): AppointmentRecord
    {
        $tenant = $this->tenants->findById($input->tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $now = $this->clock->now();

        $current = $this->appointments->findById($input->appointmentId);

        if ($current === null) {
            throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
        }

        $appointment = $this->transactions->transactional(function () use ($input, $tenant, $now, $current): AppointmentRecord {
            // El lock de la silla es la primera lectura de la transacción.
            $this->appointments->lockBarber($current->barberId);

            $appointment = $this->appointments->findById($input->appointmentId);

            if ($appointment === null) {
                throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
            }

            $this->stateMachine->assertTransition($appointment->status, AppointmentStatus::NoShow);

            $graceDeadline = $appointment->start->modify(
                sprintf('+%d minutes', $tenant->settings->graceMinutes),
            );

            if ($now < $graceDeadline) {
                throw new DomainException(
                    'NO_SHOW_TOO_EARLY',
                    'Aún no se cumple el tiempo de gracia para marcar la inasistencia.',
                    409,
                );
            }

            $noShow = $this->appointments->updateStatus($appointment->id, AppointmentStatus::NoShow);

            $this->audit->record(
                $input->tenantId,
                'appointment.no_show',
                actorId: $input->actorId,
                entityType: 'appointment',
                entityId: $noShow->id,
                before: ['status' => $appointment->status->value],
                after: ['status' => $noShow->status->value],
            );

            return $noShow;
        });

        $this->events->appointmentStatusChanged($appointment);

        return $appointment;
    }
}
