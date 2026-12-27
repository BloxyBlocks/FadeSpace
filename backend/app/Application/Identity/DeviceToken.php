<?php

declare(strict_types=1);

namespace App\Application\Identity;

use DateTimeImmutable;

final readonly class DeviceToken
{
    public function __construct(
        public int $id,
        public string $name,
        public ?DateTimeImmutable $lastUsedAt,
        public ?DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $createdAt,
    ) {
    }
}
