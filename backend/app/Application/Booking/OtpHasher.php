<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\PhoneNumber;

/**
 * Hash determinista del OTP; el código en claro nunca se almacena (RN-22).
 */
final readonly class OtpHasher
{
    public static function hash(PhoneNumber $phone, string $code): string
    {
        return hash('sha256', $phone->value().'|'.$code);
    }
}
