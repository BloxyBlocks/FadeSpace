<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class AvailabilityBarber
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }
}
