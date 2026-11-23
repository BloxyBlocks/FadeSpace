<?php

declare(strict_types=1);

namespace App\Application\Identity;

final readonly class StaffSession
{
    public function __construct(
        public StaffRecord $staff,
        public IssuedAccessToken $token,
    ) {
    }
}
