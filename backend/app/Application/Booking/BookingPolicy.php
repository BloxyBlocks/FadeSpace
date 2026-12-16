<?php

declare(strict_types=1);

namespace App\Application\Booking;

/**
 * Parámetros operativos de la reserva (ADR-003, ADR-006, RN-11, RN-22).
 */
final readonly class BookingPolicy
{
    public function __construct(
        public int $otpTtlSeconds = 300,
        public int $otpMaxAttempts = 5,
        public int $otpPhoneLimit = 3,
        public int $otpIpLimit = 10,
        public int $otpWindowSeconds = 3600,
        public int $holdTtlSeconds = 180,
        public int $customerTokenDays = 30,
        public int $pendingExpiryMinutes = 60,
    ) {
    }
}
