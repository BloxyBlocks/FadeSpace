<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\TimeRange;
use DateTimeImmutable;

final readonly class SlotHold
{
    public function __construct(
        public string $id,
        public string $sessionId,
        public int $barberId,
        public string $localDate,
        public TimeRange $range,
        public DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @return array{id: string, barber_id: int, date: string, start: string, end: string, expires_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'barber_id' => $this->barberId,
            'date' => $this->localDate,
            'start' => $this->range->start->format(DATE_ATOM),
            'end' => $this->range->end->format(DATE_ATOM),
            'expires_at' => $this->expiresAt->format(DATE_ATOM),
        ];
    }
}
