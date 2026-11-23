<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Application\Identity\StaffRecord;

final readonly class ProvisionedTenant
{
    public function __construct(
        public TenantRecord $tenant,
        public StaffRecord $admin,
    ) {
    }
}
