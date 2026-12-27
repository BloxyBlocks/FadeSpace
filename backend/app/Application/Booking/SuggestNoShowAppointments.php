<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;

/**
 * Sugiere citas confirmadas que ya superaron el tiempo de gracia (RN-20).
 */
final readonly class SuggestNoShowAppointments
{
    public function __construct(
        private TenantStore $tenants,
        private AppointmentStore $appointments,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<AppointmentRecord>
     */
    public function list(TenantId $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $threshold = $this->clock->now()->modify(
            sprintf('-%d minutes', $tenant->settings->graceMinutes),
        );

        return $this->appointments->listConfirmedStartedBefore($threshold);
    }
}
