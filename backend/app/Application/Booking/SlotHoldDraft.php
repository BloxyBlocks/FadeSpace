<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final readonly class SlotHoldDraft
{
    public function __construct(
        public string $sessionId,
        public int $barberId,
        public string $localDate,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public int $ttlSeconds,
    ) {
    }
}
