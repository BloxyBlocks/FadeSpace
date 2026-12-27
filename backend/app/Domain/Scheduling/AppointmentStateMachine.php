<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Shared\DomainException;

/**
 * Transiciones válidas del ciclo de vida de una cita (RN-17).
 */
final readonly class AppointmentStateMachine
{
    /**
     * @var array<string, list<AppointmentStatus>>
     */
    private const TRANSITIONS = [
        'pending' => [AppointmentStatus::Confirmed, AppointmentStatus::Cancelled],
        'confirmed' => [AppointmentStatus::InChair, AppointmentStatus::Cancelled, AppointmentStatus::NoShow],
        'in_chair' => [AppointmentStatus::Completed],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    public function canTransition(AppointmentStatus $from, AppointmentStatus $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value], true);
    }

    public function assertTransition(AppointmentStatus $from, AppointmentStatus $to): void
    {
        if (! $this->canTransition($from, $to)) {
            throw new DomainException(
                'INVALID_STATUS_TRANSITION',
                sprintf('No se puede pasar de %s a %s.', $from->value, $to->value),
                409,
            );
        }
    }

    /**
     * @return list<AppointmentStatus>
     */
    public function allowedFrom(AppointmentStatus $from): array
    {
        return self::TRANSITIONS[$from->value];
    }
}
