<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class AppointmentServiceDraft
{
    public function __construct(
        public int $serviceId,
        public string $serviceName,
        public string $price,
        public int $durationMinutes,
        public int $bufferMinutes,
        public int $position,
    ) {
    }
}
