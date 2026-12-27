<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\TenantId;
use DateTimeImmutable;

final readonly class RescheduleAppointmentInput
{
    public function __construct(
        public TenantId $tenantId,
        public int $appointmentId,
        public DateTimeImmutable $start,
        public ?int $customerId = null,
        public ?int $actorId = null,
    ) {
    }
}
