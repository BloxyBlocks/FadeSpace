<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Shared\DomainException;

/**
 * Franja de trabajo semanal de un barbero (RF-07, RN-09).
 *
 * `weekday` usa la convención de la especificación: `0` = domingo … `6` = sábado.
 * Las horas están en hora local del tenant y usan el formato `HH:MM`.
 */
final readonly class ScheduleWindow
{
    public function __construct(
        public int $weekday,
        public string $startsAt,
        public string $endsAt,
    ) {
        if ($weekday < 0 || $weekday > 6) {
            throw self::invalid('El día de la semana debe estar entre 0 (domingo) y 6 (sábado).');
        }

        if (! self::isValidTime($startsAt) || ! self::isValidTime($endsAt)) {
            throw self::invalid('Las horas del horario deben usar el formato HH:MM.');
        }

        if ($startsAt >= $endsAt) {
            throw self::invalid('La hora de inicio debe ser anterior a la hora de fin.');
        }
    }

    public function overlaps(self $other): bool
    {
        return $this->weekday === $other->weekday
            && $this->startsAt < $other->endsAt
            && $other->startsAt < $this->endsAt;
    }

    /**
     * @return array{weekday: int, start_time: string, end_time: string}
     */
    public function toArray(): array
    {
        return [
            'weekday' => $this->weekday,
            'start_time' => $this->startsAt,
            'end_time' => $this->endsAt,
        ];
    }

    private static function isValidTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    private static function invalid(string $message): DomainException
    {
        return new DomainException('INVALID_SCHEDULE', $message, 422);
    }
}
