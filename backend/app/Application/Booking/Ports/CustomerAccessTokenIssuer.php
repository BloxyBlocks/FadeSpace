<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\CustomerRecord;
use App\Application\Booking\IssuedCustomerToken;
use DateTimeImmutable;

interface CustomerAccessTokenIssuer
{
    public function issue(
        CustomerRecord $customer,
        string $deviceName,
        DateTimeImmutable $expiresAt,
    ): IssuedCustomerToken;

    public function revokeCurrent(): void;
}
