<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class AvailabilityQuery
{
    /**
     * @param  list<int>  $serviceIds
     */
    public function __construct(
        public array $serviceIds,
        public ?int $barberId,
        public string $date,
    ) {
    }
}
