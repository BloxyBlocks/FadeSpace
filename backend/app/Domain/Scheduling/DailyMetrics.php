<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * KPIs de la jornada: citas por estado y ocupación por silla (RF-39, T-153).
 */
final readonly class DailyMetrics
{
    /**
     * @param  array<int, ChairOccupancy>  $chairs  Indexado por id de barbero
     */
    public function __construct(
        public string $date,
        public int $appointmentsTotal,
        public int $pending,
        public int $confirmed,
        public int $inChair,
        public int $completed,
        public int $cancelled,
        public int $noShows,
        public int $bookedMinutes,
        public int $availableMinutes,
        public float $occupancyPercentage,
        public array $chairs,
    ) {
    }

    /**
     * Citas que llegaron a la silla (en curso o terminadas).
     */
    public function attended(): int
    {
        return $this->inChair + $this->completed;
    }

    public function activeAppointments(): int
    {
        return $this->pending + $this->confirmed + $this->inChair;
    }
}
