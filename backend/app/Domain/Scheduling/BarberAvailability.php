<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * Disponibilidad calculada para un barbero concreto.
 */
final readonly class BarberAvailability
{
    /**
     * @param  list<Slot>  $slots
     */
    public function __construct(
        public int $barberId,
        public array $slots,
    ) {
    }
}
