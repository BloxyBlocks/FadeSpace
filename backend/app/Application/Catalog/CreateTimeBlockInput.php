<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Domain\Catalog\TimeBlockReason;
use DateTimeImmutable;

final readonly class CreateTimeBlockInput
{
    public function __construct(
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public TimeBlockReason $reason,
        public ?int $createdBy = null,
    ) {
    }
}
