<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotResolved;

/**
 * Tenant de la petición, job o comando en curso.
 *
 * Se registra como *scoped*, de modo que Laravel lo reinicia entre peticiones
 * y entre jobs de una misma cola. El único punto que lo asigna en HTTP es
 * `ResolveTenant` (ADR-001).
 */
final class TenantContext
{
    private ?TenantId $tenantId = null;

    private ?TenantRecord $tenant = null;

    public function set(TenantId $tenantId, ?TenantRecord $tenant = null): void
    {
        $this->tenantId = $tenantId;
        $this->tenant = $tenant;
    }

    public function id(): ?TenantId
    {
        return $this->tenantId;
    }

    public function requireId(): TenantId
    {
        if ($this->tenantId === null) {
            throw new TenantNotResolved();
        }

        return $this->tenantId;
    }

    public function tenant(): ?TenantRecord
    {
        return $this->tenant;
    }

    public function isResolved(): bool
    {
        return $this->tenantId !== null;
    }

    public function forget(): void
    {
        $this->tenantId = null;
        $this->tenant = null;
    }
}
