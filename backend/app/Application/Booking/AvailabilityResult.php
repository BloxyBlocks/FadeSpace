<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class AvailabilityResult
{
    /**
     * @param  list<AvailabilityBarber>  $barbers
     * @param  list<AvailabilitySlot>  $slots
     */
    public function __construct(
        public string $date,
        public string $timezone,
        public int $occupiedMinutes,
        public int $bufferMinutes,
        public array $barbers,
        public array $slots,
    ) {
    }
}
