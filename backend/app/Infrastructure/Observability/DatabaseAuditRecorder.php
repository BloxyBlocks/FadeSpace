<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use App\Application\Shared\AuditRecorder;
use App\Domain\Shared\TenantId;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Persiste eventos de auditoría en `audit_logs` (RF-38).
 *
 * El `tenant_id` se recibe explícitamente para que la provisión de un tenant
 * pueda auditarse antes de que exista un contexto de petición.
 */
final readonly class DatabaseAuditRecorder implements AuditRecorder
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     *
     * @throws JsonException
     */
    public function record(
        TenantId $tenantId,
        string $action,
        ?int $actorId = null,
        ?string $entityType = null,
        int|string|null $entityId = null,
        array $before = [],
        array $after = [],
    ): void {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId->value(),
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'before' => $before === [] ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === [] ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
