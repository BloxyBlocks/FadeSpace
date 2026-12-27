<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Role;
use App\Domain\Shared\TenantId;

final readonly class StaffDraft
{
    public function __construct(
        public TenantId $tenantId,
        public string $name,
        public string $phone,
        public ?string $email,
        public string $passwordHash,
        public Role $role,
        public ?CommissionType $commissionType = null,
        public ?string $commissionRate = null,
        public bool $isActive = true,
    ) {
    }
}
