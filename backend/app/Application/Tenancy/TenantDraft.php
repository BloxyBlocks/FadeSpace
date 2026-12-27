<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;

final readonly class TenantDraft
{
    public function __construct(
        public TenantDomain $domain,
        public string $businessName,
        public Plan $plan,
        public TenantSettings $settings,
    ) {
    }
}
