<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\TimeRange;

final readonly class AvailabilitySlot
{
    /**
     * @param  list<int>  $barberIds
     */
    public function __construct(
        public TimeRange $range,
        public array $barberIds,
    ) {
    }
}
