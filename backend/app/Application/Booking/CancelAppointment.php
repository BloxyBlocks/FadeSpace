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
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;

/**
 * Cancelación por el cliente o el personal (RF-13, RF-16, RN-16, RN-17).
 */
final readonly class CancelAppointment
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

    public function cancel(CancelAppointmentInput $input): AppointmentRecord
    {
        $tenant = $this->tenants->findById($input->tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $current = $this->requireAppointment($input);

        $appointment = $this->transactions->transactional(function () use ($input, $tenant, $current): AppointmentRecord {
            // Bloquear la silla antes de cualquier lectura consistente evita el
            // snapshot obsoleto de InnoDB REPEATABLE READ (ver ConfirmAppointment).
            $this->appointments->lockBarber($current->barberId);

            $appointment = $this->requireAppointment($input);
            $this->stateMachine->assertTransition($appointment->status, AppointmentStatus::Cancelled);

            $now = $this->clock->now();

            if ($input->cancelledBy === CancelledBy::Customer) {
                $deadline = $appointment->start->modify(
                    sprintf('-%d minutes', $tenant->settings->cancelWindowMinutes),
                );

                if ($now > $deadline) {
                    throw new DomainException(
                        'CANCELLATION_WINDOW_CLOSED',
                        'La ventana de cancelación ya cerró. Contacta a la barbería.',
                        409,
                    );
                }
            }

            $cancelled = $this->appointments->updateStatus(
                $appointment->id,
                AppointmentStatus::Cancelled,
                $now,
                $input->cancelledBy,
                $input->reason,
            );

            $this->audit->record(
                $input->tenantId,
                'appointment.cancelled',
                actorId: $input->actorId,
                entityType: 'appointment',
                entityId: $cancelled->id,
                before: ['status' => $appointment->status->value],
                after: [
                    'status' => $cancelled->status->value,
                    'cancelled_by' => $input->cancelledBy->value,
                    'cancel_reason' => $input->reason,
                ],
            );

            return $cancelled;
        });

        $this->events->appointmentCancelled($appointment);

        return $appointment;
    }

    private function requireAppointment(CancelAppointmentInput $input): AppointmentRecord
    {
        $appointment = $input->customerId === null
            ? $this->appointments->findById($input->appointmentId)
            : $this->appointments->findForCustomer($input->customerId, $input->appointmentId);

        if ($appointment === null) {
            throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
        }

        return $appointment;
    }
}
