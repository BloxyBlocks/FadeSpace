<?php

declare(strict_types=1);

namespace App\Application\Identity\Ports;

use App\Application\Identity\DeviceToken;
use App\Application\Identity\IssuedAccessToken;
use App\Application\Identity\StaffRecord;
use DateTimeImmutable;

interface AccessTokenIssuer
{
    public function issue(StaffRecord $staff, string $deviceName, DateTimeImmutable $expiresAt): IssuedAccessToken;

    public function currentTokenId(): ?int;

    public function revokeCurrent(): void;

    public function revoke(int $staffId, int $tokenId): bool;

    /**
     * @return list<DeviceToken>
     */
    public function listDevices(int $staffId): array;
}
