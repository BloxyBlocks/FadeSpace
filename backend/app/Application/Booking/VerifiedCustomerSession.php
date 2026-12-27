<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final readonly class VerifiedCustomerSession
{
    public function __construct(
        public CustomerRecord $customer,
        public IssuedCustomerToken $token,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
