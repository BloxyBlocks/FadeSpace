<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\OtpCode;
use App\Domain\Shared\PhoneNumber;

interface OtpStore
{
    public function get(PhoneNumber $phone): ?OtpCode;

    public function put(PhoneNumber $phone, string $hash, int $ttlSeconds): void;

    public function incrementAttempts(PhoneNumber $phone): int;

    public function delete(PhoneNumber $phone): void;
}
