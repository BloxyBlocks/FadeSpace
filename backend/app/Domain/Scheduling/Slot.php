<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Shared\TimeRange;

/**
 * Franja disponible con su rango ocupado (servicios + buffer).
 */
final readonly class Slot
{
    public function __construct(public TimeRange $range)
    {
    }

    /**
     * @return array{start: string, end: string}
     */
    public function toArray(): array
    {
        return $this->range->toArray();
    }
}
