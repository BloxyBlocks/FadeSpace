<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;

/**
 * Vista de solo lectura de un tenant que consume la capa de aplicación.
 */
final readonly class TenantRecord
{
    public function __construct(
        public TenantId $id,
        public TenantDomain $domain,
        public string $businessName,
        public Plan $plan,
        public TenantStatus $status,
        public TenantSettings $settings,
    ) {
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }
}
