<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Domain\Shared\PhoneNumber;

/**
 * Puerto de entrega del OTP (ADR-006). La implementación decide el proveedor.
 */
interface OtpChannel
{
    public function send(PhoneNumber $phone, string $code): void;
}
