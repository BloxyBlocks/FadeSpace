<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\TenantId;

final readonly class CancelAppointmentInput
{
    public function __construct(
        public TenantId $tenantId,
        public int $appointmentId,
        public CancelledBy $cancelledBy,
        public ?int $customerId = null,
        public ?string $reason = null,
        public ?int $actorId = null,
    ) {
    }
}
