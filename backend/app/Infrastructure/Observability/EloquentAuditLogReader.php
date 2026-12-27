<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use App\Application\Audit\AuditLogEntry;
use App\Application\Audit\AuditLogFilter;
use App\Application\Audit\AuditLogPage;
use App\Application\Audit\Ports\AuditLogReader;
use App\Domain\Shared\TenantId;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Lectura paginada de `audit_logs` (RF-38, T-154).
 *
 * El `tenant_id` se aplica como primer filtro de toda consulta; el nombre del
 * actor se resuelve con un `LEFT JOIN` acotado al mismo tenant.
 */
final readonly class EloquentAuditLogReader implements AuditLogReader
{
    public function search(TenantId $tenantId, AuditLogFilter $filter): AuditLogPage
    {
        $query = $this->baseQuery($tenantId);

        if ($filter->action !== null && $filter->action !== '') {
            $query->where('a.action', $filter->action);
        }

        if ($filter->actorId !== null) {
            $query->where('a.user_id', $filter->actorId);
        }

        if ($filter->entityType !== null && $filter->entityType !== '') {
            $query->where('a.entity_type', $filter->entityType);
        }

        if ($filter->from !== null && $filter->from !== '') {
            $query->where('a.created_at', '>=', $filter->from.' 00:00:00');
        }

        if ($filter->to !== null && $filter->to !== '') {
            $query->where('a.created_at', '<=', $filter->to.' 23:59:59');
        }

        $total = (clone $query)->count();

        $perPage = max(1, min(100, $filter->perPage));
        $page = max(1, $filter->page);

        $rows = $query
            ->select(['a.*', 'u.name as actor_name'])
            ->orderByDesc('a.created_at')
            ->orderByDesc('a.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $entries[] = $this->toEntry($data);
        }

        return new AuditLogPage(
            entries: $entries,
            total: $total,
            page: $page,
            perPage: $perPage,
        );
    }

    public function actions(TenantId $tenantId): array
    {
        $actions = DB::table('audit_logs')
            ->where('tenant_id', $tenantId->value())
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $normalized = [];

        foreach ($actions as $action) {
            if (is_string($action) && $action !== '') {
                $normalized[] = $action;
            }
        }

        return $normalized;
    }

    private function baseQuery(TenantId $tenantId): Builder
    {
        return DB::table('audit_logs as a')
            ->leftJoin('users as u', function (JoinClause $join): void {
                $join->on('u.id', '=', 'a.user_id')
                    ->on('u.tenant_id', '=', 'a.tenant_id');
            })
            ->where('a.tenant_id', $tenantId->value());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function toEntry(array $data): AuditLogEntry
    {
        return new AuditLogEntry(
            id: (int) ($data['id'] ?? 0),
            action: (string) ($data['action'] ?? ''),
            actorId: isset($data['user_id']) ? (int) $data['user_id'] : null,
            actorName: isset($data['actor_name']) && is_string($data['actor_name'])
                ? $data['actor_name']
                : null,
            entityType: isset($data['entity_type']) && is_string($data['entity_type'])
                ? $data['entity_type']
                : null,
            entityId: isset($data['entity_id']) && is_scalar($data['entity_id'])
                ? (string) $data['entity_id']
                : null,
            ip: isset($data['ip']) && is_string($data['ip']) ? $data['ip'] : null,
            createdAt: new DateTimeImmutable(
                (string) ($data['created_at'] ?? 'now'),
                new DateTimeZone('UTC'),
            ),
            before: $this->decode($data['before'] ?? null),
            after: $this->decode($data['after'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
