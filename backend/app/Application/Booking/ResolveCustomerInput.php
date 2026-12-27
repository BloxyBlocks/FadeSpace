<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\PhoneNumber;

final readonly class ResolveCustomerInput
{
    public function __construct(
        public string $name,
        public PhoneNumber $phone,
        public bool $consent,
        public bool $whatsappOptIn = false,
    ) {
    }
}
