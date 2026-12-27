<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final readonly class OtpCode
{
    public function __construct(
        public string $hash,
        public int $attempts,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
