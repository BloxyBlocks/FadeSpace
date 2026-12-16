<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * Ciclo de vida de una cita (RF-15, RN-17).
 */
enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case InChair = 'in_chair';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Estados que ocupan la agenda (RN-09).
     */
    public function occupiesAgenda(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::InChair], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::NoShow], true);
    }
}
