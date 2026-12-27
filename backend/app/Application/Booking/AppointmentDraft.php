<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\AppointmentStatus;
use DateTimeImmutable;

final readonly class AppointmentDraft
{
    /**
     * @param  list<AppointmentServiceDraft>  $services
     */
    public function __construct(
        public string $bookingReference,
        public int $barberId,
        public int $customerId,
        public AppointmentStatus $status,
        public string $scheduledDate,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public int $bufferMinutes,
        public string $totalPrice,
        public AppointmentSource $source,
        public ?string $idempotencyKey,
        public bool $isWalkIn,
        public array $services,
    ) {
    }
}
