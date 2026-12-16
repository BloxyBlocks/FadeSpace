<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Filtros de la vista de auditoría (RF-38, US-21, T-154).
 */
final readonly class AuditLogFilter
{
    public function __construct(
        public ?string $action = null,
        public ?int $actorId = null,
        public ?string $entityType = null,
        public ?string $from = null,
        public ?string $to = null,
        public int $page = 1,
        public int $perPage = 25,
    ) {
    }
}
