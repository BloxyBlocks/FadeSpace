<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final readonly class CreateSlotHoldInput
{
    /**
     * @param  list<int>  $serviceIds
     */
    public function __construct(
        public array $serviceIds,
        public int $barberId,
        public DateTimeImmutable $start,
        public string $sessionId,
    ) {
    }
}
