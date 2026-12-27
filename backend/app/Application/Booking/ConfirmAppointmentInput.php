<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Shared\TenantId;
use DateTimeImmutable;

final readonly class ConfirmAppointmentInput
{
    /**
     * @param  list<int>  $serviceIds
     */
    public function __construct(
        public TenantId $tenantId,
        public int $customerId,
        public int $barberId,
        public array $serviceIds,
        public DateTimeImmutable $start,
        public string $idempotencyKey,
        public ?string $holdId = null,
        public AppointmentSource $source = AppointmentSource::Web,
        public bool $isWalkIn = false,
        public ?int $actorId = null,
    ) {
    }
}
