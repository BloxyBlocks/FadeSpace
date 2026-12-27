<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class IssuedCustomerToken
{
    public function __construct(
        public int $id,
        public string $plainTextToken,
    ) {
    }
}
