<?php

declare(strict_types=1);

namespace App\Application\Tenancy\Ports;

use App\Application\Tenancy\TenantDraft;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\TenantDomain;

interface TenantStore
{
    public function create(TenantDraft $draft): TenantRecord;

    public function findByDomain(TenantDomain $domain): ?TenantRecord;

    public function findById(TenantId $id): ?TenantRecord;
}
