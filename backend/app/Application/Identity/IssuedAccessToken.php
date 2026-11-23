<?php

declare(strict_types=1);

namespace App\Application\Identity;

use DateTimeImmutable;

final readonly class IssuedAccessToken
{
    public function __construct(
        public int $id,
        public string $plainTextToken,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
