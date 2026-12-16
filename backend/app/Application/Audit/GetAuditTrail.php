<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Application\Audit\Ports\AuditLogReader;
use App\Domain\Shared\TenantId;

/**
 * Caso de uso de la vista de auditoría filtrable (RF-38, US-21, T-154).
 */
final readonly class GetAuditTrail
{
    public function __construct(private AuditLogReader $reader)
    {
    }

    public function handle(TenantId $tenantId, AuditLogFilter $filter): AuditLogPage
    {
        return $this->reader->search($tenantId, $filter);
    }

    /**
     * @return list<string>
     */
    public function actions(TenantId $tenantId): array
    {
        return $this->reader->actions($tenantId);
    }
}
