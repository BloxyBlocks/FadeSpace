<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Identity\CommissionType;
use App\Domain\Shared\PhoneNumber;

final readonly class CreateBarberInput
{
    public function __construct(
        public string $name,
        public PhoneNumber $phone,
        public ?string $email,
        public string $password,
        public CommissionType $commissionType,
        public string $commissionRate,
    ) {
    }
}
