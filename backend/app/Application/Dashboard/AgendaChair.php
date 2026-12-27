<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Application\Booking\AppointmentRecord;

/**
 * Silla de la agenda diaria con sus citas ordenadas (RF-17, T-152).
 */
final readonly class AgendaChair
{
    /**
     * @param  list<AppointmentRecord>  $appointments
     */
    public function __construct(
        public int $barberId,
        public string $name,
        public bool $isActive,
        public array $appointments,
    ) {
    }

    public function bookedMinutes(): int
    {
        $minutes = 0;

        foreach ($this->appointments as $appointment) {
            if (! $appointment->status->occupiesAgenda()) {
                continue;
            }

            $minutes += max(
                0,
                intdiv($appointment->end->getTimestamp() - $appointment->start->getTimestamp(), 60),
            );
        }

        return $minutes;
    }
}
