<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Shared\TenantId;

/**
 * Registro de auditoría de operaciones críticas (RF-38).
 *
 * T-146 añadirá el *listener* transaccional de base de datos; en E-02 se
 * persisten los eventos de identidad en `audit_logs`.
 */
interface AuditRecorder
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        TenantId $tenantId,
        string $action,
        ?int $actorId = null,
        ?string $entityType = null,
        int|string|null $entityId = null,
        array $before = [],
        array $after = [],
    ): void;
}
