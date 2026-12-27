<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;

/**
 * Horario de atención semanal del tenant (RF-06, RN-10).
 *
 * Siempre contiene los siete días, ordenados de domingo (`0`) a sábado (`6`).
 */
final readonly class BusinessHours
{
    /**
     * @var list<BusinessDay>
     */
    public array $days;

    /**
     * @param  list<BusinessDay>  $days
     */
    public function __construct(array $days)
    {
        if (count($days) !== 7) {
            throw self::invalid('El horario de atención debe incluir los siete días de la semana.');
        }

        $byWeekday = [];

        foreach ($days as $day) {
            if (isset($byWeekday[$day->weekday])) {
                throw self::invalid('El horario de atención no puede repetir un día de la semana.');
            }

            $byWeekday[$day->weekday] = $day;
        }

        ksort($byWeekday);

        if (array_keys($byWeekday) !== range(0, 6)) {
            throw self::invalid('El horario de atención debe incluir los días 0 a 6 sin huecos.');
        }

        $this->days = array_values($byWeekday);
    }

    public static function defaults(): self
    {
        $days = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $days[] = $weekday === 0
                ? BusinessDay::closed(0)
                : BusinessDay::open($weekday, '09:00', '19:00');
        }

        return new self($days);
    }

    /**
     * @param  array<int, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $byWeekday = [];

        foreach ($data as $entry) {
            if (! is_array($entry)) {
                throw self::invalid('Cada día del horario de atención debe ser un objeto.');
            }

            $weekday = $entry['weekday'] ?? null;

            if (! is_int($weekday)) {
                throw self::invalid('Cada día del horario de atención debe indicar su número de día.');
            }

            $isOpen = (bool) ($entry['is_open'] ?? false);
            $opensAt = $entry['opens_at'] ?? '09:00';
            $closesAt = $entry['closes_at'] ?? '19:00';

            if (! is_string($opensAt) || ! is_string($closesAt)) {
                throw self::invalid('Las horas de atención deben ser texto en formato HH:MM.');
            }

            $byWeekday[$weekday] = new BusinessDay($weekday, $isOpen, $opensAt, $closesAt);
        }

        return new self(array_values($byWeekday));
    }

    public function forWeekday(int $weekday): BusinessDay
    {
        foreach ($this->days as $day) {
            if ($day->weekday === $weekday) {
                return $day;
            }
        }

        throw self::invalid('El día de la semana no existe en el horario de atención.');
    }

    /**
     * @return list<array{weekday: int, is_open: bool, opens_at: string, closes_at: string}>
     */
    public function toArray(): array
    {
        return array_map(
            static fn (BusinessDay $day): array => $day->toArray(),
            $this->days,
        );
    }

    private static function invalid(string $message): DomainException
    {
        return new DomainException('INVALID_TENANT_SETTINGS', $message, 422);
    }
}
