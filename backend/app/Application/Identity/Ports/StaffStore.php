<?php

declare(strict_types=1);

namespace App\Application\Identity\Ports;

use App\Application\Identity\StaffDraft;
use App\Application\Identity\StaffRecord;
use App\Domain\Identity\CommissionType;
use DateTimeImmutable;

/**
 * Puerto de persistencia del personal. Las implementaciones aplican el
 * `TenantScope` global, de modo que ninguna consulta cruza de tenant.
 */
interface StaffStore
{
    public function create(StaffDraft $draft): StaffRecord;

    public function findById(int $id): ?StaffRecord;

    public function findActiveByPhone(string $phone): ?StaffRecord;

    public function phoneExists(string $phone, ?int $exceptId = null): bool;

    public function emailExists(string $email, ?int $exceptId = null): bool;

    public function countActiveBarbers(): int;

    /**
     * @return list<StaffRecord>
     */
    public function listBarbers(bool $includeInactive = false): array;

    public function updateProfile(int $id, string $name, ?string $email): StaffRecord;

    public function updateCommission(int $id, CommissionType $type, string $rate): StaffRecord;

    public function setActive(int $id, bool $active): StaffRecord;

    public function markLogin(int $id, DateTimeImmutable $at): void;
}
