<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use DateTimeImmutable;

/**
 * Datos mínimos de una cita para calcular las métricas del día (RF-39).
 *
 * Es un objeto de dominio puro: no conoce Eloquent ni la zona horaria del
 * tenant, porque las horas llegan ya en UTC.
 */
final readonly class AppointmentMetric
{
    public function __construct(
        public int $barberId,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public AppointmentStatus $status,
    ) {
    }

    /**
     * Minutos que la cita ocupa en la silla.
     */
    public function minutes(): int
    {
        $seconds = $this->end->getTimestamp() - $this->start->getTimestamp();

        return max(0, intdiv($seconds, 60));
    }

    /**
     * Una cita completada también consumió la silla de esa jornada.
     */
    public function consumesChair(): bool
    {
        return $this->status->occupiesAgenda() || $this->status === AppointmentStatus::Completed;
    }
}
