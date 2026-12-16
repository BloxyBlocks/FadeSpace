<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * Ocupación de una silla en la jornada (RF-39, T-153).
 */
final readonly class ChairOccupancy
{
    public function __construct(
        public int $barberId,
        public int $appointments,
        public int $bookedMinutes,
        public int $availableMinutes,
        public float $occupancyPercentage,
    ) {
    }
}
