<?php

declare(strict_types=1);

namespace App\Application\Catalog;

/**
 * Franja semanal persistida de un barbero (RF-07).
 */
final readonly class BarberScheduleRecord
{
    public function __construct(
        public int $id,
        public int $barberId,
        public int $weekday,
        public string $startTime,
        public string $endTime,
    ) {
    }

    /**
     * @return array{id: int, barber_id: int, weekday: int, start_time: string, end_time: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'barber_id' => $this->barberId,
            'weekday' => $this->weekday,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
        ];
    }
}
