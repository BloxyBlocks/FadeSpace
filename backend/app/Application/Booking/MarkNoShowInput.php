<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\TenantId;

final readonly class MarkNoShowInput
{
    public function __construct(
        public TenantId $tenantId,
        public int $appointmentId,
        public ?int $actorId = null,
    ) {
    }
}
