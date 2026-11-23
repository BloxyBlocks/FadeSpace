<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Role;
use App\Domain\Shared\TenantId;
use DateTimeImmutable;

final readonly class StaffRecord
{
    public function __construct(
        public int $id,
        public TenantId $tenantId,
        public string $name,
        public string $phone,
        public ?string $email,
        public string $passwordHash,
        public Role $role,
        public ?CommissionType $commissionType,
        public ?string $commissionRate,
        public bool $isActive,
        public ?DateTimeImmutable $lastLoginAt,
    ) {
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function isBarber(): bool
    {
        return $this->role->isBarber();
    }
}
