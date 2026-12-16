<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * Barbero y franja elegidos por "Primer disponible".
 */
final readonly class SelectedSlot
{
    public function __construct(
        public int $barberId,
        public Slot $slot,
    ) {
    }
}
