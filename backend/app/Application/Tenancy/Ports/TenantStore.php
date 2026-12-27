<?php

declare(strict_types=1);

namespace App\Application\Tenancy\Ports;

use App\Application\Tenancy\TenantDraft;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;

interface TenantStore
{
    public function create(TenantDraft $draft): TenantRecord;

    public function findByDomain(TenantDomain $domain): ?TenantRecord;

    public function findById(TenantId $id): ?TenantRecord;

    /**
     * Tenants activos, usados por los comandos programados que recorren todas
     * las barberías (T-145).
     *
     * @return list<TenantRecord>
     */
    public function listAll(): array;

    public function updateSettings(TenantId $id, TenantSettings $settings): TenantRecord;
}
