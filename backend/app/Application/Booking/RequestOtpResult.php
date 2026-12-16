<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final readonly class RequestOtpResult
{
    public function __construct(
        public CustomerRecord $customer,
        public DateTimeImmutable $expiresAt,
        public string $code,
    ) {
    }
}
