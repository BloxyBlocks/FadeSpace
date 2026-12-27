<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Domain\Catalog\TimeBlockReason;
use DateTimeImmutable;

/**
 * Bloqueo de tiempo persistido (RF-07).
 */
final readonly class TimeBlockRecord
{
    public function __construct(
        public int $id,
        public int $barberId,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public TimeBlockReason $reason,
        public ?int $createdBy,
    ) {
    }

    /**
     * @return array{id: int, barber_id: int, starts_at: string, ends_at: string, reason: string, created_by: int|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'barber_id' => $this->barberId,
            'starts_at' => $this->startsAt->format(DATE_ATOM),
            'ends_at' => $this->endsAt->format(DATE_ATOM),
            'reason' => $this->reason->value,
            'created_by' => $this->createdBy,
        ];
    }
}
