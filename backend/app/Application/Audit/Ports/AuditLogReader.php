<?php

declare(strict_types=1);

namespace App\Application\Audit\Ports;

use App\Application\Audit\AuditLogFilter;
use App\Application\Audit\AuditLogPage;
use App\Domain\Shared\TenantId;

/**
 * Lectura del rastro de auditoría (RF-38). Las implementaciones aplican
 * siempre el `tenant_id` recibido (C-03).
 */
interface AuditLogReader
{
    public function search(TenantId $tenantId, AuditLogFilter $filter): AuditLogPage;

    /**
     * Acciones distintas registradas por el tenant, para poblar el filtro.
     *
     * @return list<string>
     */
    public function actions(TenantId $tenantId): array;
}
