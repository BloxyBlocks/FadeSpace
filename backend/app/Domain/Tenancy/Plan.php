<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * Planes SaaS de v1.0 (`01-spec.md` §9, OQ-01).
 */
enum Plan: string
{
    case FreeChair = 'free_chair';
    case ProBarbershop = 'pro_barbershop';
    case Enterprise = 'enterprise';

    /**
     * Número máximo de barberos activos, o `null` si no hay límite.
     */
    public function maxActiveBarbers(): ?int
    {
        return match ($this) {
            self::FreeChair => 1,
            self::ProBarbershop, self::Enterprise => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::FreeChair => 'Silla libre',
            self::ProBarbershop => 'Barbería pro',
            self::Enterprise => 'Empresa',
        };
    }
}
