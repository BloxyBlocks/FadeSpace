<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Identity\CommissionType;

final readonly class UpdateBarberInput
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?CommissionType $commissionType = null,
        public ?string $commissionRate = null,
    ) {
    }

    public function hasCommissionChange(): bool
    {
        return $this->commissionType !== null && $this->commissionRate !== null;
    }
}
