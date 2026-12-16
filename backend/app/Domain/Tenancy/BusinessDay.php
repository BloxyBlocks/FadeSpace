<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;

/**
 * Horario de atención de un día de la semana (`0` = domingo … `6` = sábado).
 *
 * Se guarda dentro de `tenants.settings.business_hours` en hora local del
 * tenant. Los días cerrados conservan horas por defecto, pero no se usan.
 */
final readonly class BusinessDay
{
    public function __construct(
        public int $weekday,
        public bool $isOpen,
        public string $opensAt = '09:00',
        public string $closesAt = '19:00',
    ) {
        if ($weekday < 0 || $weekday > 6) {
            throw self::invalid('El día de la semana debe estar entre 0 (domingo) y 6 (sábado).');
        }

        if (! self::isValidTime($opensAt) || ! self::isValidTime($closesAt)) {
            throw self::invalid('Las horas de atención deben usar el formato HH:MM.');
        }

        if ($this->isOpen && $opensAt >= $closesAt) {
            throw self::invalid('La hora de apertura debe ser anterior a la de cierre.');
        }
    }

    public static function open(int $weekday, string $opensAt, string $closesAt): self
    {
        return new self($weekday, true, $opensAt, $closesAt);
    }

    public static function closed(int $weekday): self
    {
        return new self($weekday, false);
    }

    /**
     * Indica si una franja `[start, end)` cabe dentro del horario de atención.
     */
    public function contains(string $start, string $end): bool
    {
        return $this->isOpen
            && $start >= $this->opensAt
            && $end <= $this->closesAt;
    }

    /**
     * @return array{weekday: int, is_open: bool, opens_at: string, closes_at: string}
     */
    public function toArray(): array
    {
        return [
            'weekday' => $this->weekday,
            'is_open' => $this->isOpen,
            'opens_at' => $this->opensAt,
            'closes_at' => $this->closesAt,
        ];
    }

    private static function isValidTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    private static function invalid(string $message): DomainException
    {
        return new DomainException('INVALID_TENANT_SETTINGS', $message, 422);
    }
}
