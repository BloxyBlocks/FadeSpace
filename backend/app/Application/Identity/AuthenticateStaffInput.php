<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Shared\PhoneNumber;
use App\Domain\Shared\TenantId;

final readonly class AuthenticateStaffInput
{
    public function __construct(
        public TenantId $tenantId,
        public PhoneNumber $phone,
        public string $password,
        public string $deviceName,
    ) {
    }
}
