<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\PhoneNumber;

final readonly class VerifyOtpInput
{
    public function __construct(
        public PhoneNumber $phone,
        public string $code,
        public string $deviceName = 'web',
    ) {
    }
}
