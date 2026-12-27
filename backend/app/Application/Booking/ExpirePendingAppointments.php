<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Domain\Scheduling\AppointmentStateMachine;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\Clock;
use App\Domain\Shared\TenantId;

/**
 * Expira las citas `pending` creadas por el personal (RN-18, T-145).
 */
final readonly class ExpirePendingAppointments
{
    public function __construct(
        private AppointmentStore $appointments,
        private AppointmentStateMachine $stateMachine,
        private TransactionManager $transactions,
        private BookingEventPublisher $events,
        private AuditRecorder $audit,
        private BookingPolicy $policy,
        private Clock $clock,
    ) {
    }

    public function expire(TenantId $tenantId): int
    {
        $now = $this->clock->now();
        $cutoff = $now->modify(sprintf('-%d minutes', $this->policy->pendingExpiryMinutes));
        $expired = 0;

        foreach ($this->appointments->listPendingCreatedBefore($cutoff) as $pending) {
            $appointment = $this->transactions->transactional(function () use ($tenantId, $pending, $now): ?AppointmentRecord {
                // El lock de la silla es la primera lectura de la transacción.
                $this->appointments->lockBarber($pending->barberId);

                $appointment = $this->appointments->findById($pending->id);

                if ($appointment === null || $appointment->status !== AppointmentStatus::Pending) {
                    return null;
                }

                $this->stateMachine->assertTransition($appointment->status, AppointmentStatus::Cancelled);

                $cancelled = $this->appointments->updateStatus(
                    $appointment->id,
                    AppointmentStatus::Cancelled,
                    $now,
                    CancelledBy::System,
                    'pending_expired',
                );

                $this->audit->record(
                    $tenantId,
                    'appointment.expired',
                    entityType: 'appointment',
                    entityId: $cancelled->id,
                    before: ['status' => AppointmentStatus::Pending->value],
                    after: ['status' => $cancelled->status->value, 'reason' => 'pending_expired'],
                );

                return $cancelled;
            });

            if ($appointment !== null) {
                $this->events->appointmentCancelled($appointment);
                $expired++;
            }
        }

        return $expired;
    }
}
