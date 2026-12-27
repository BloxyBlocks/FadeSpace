<?php

declare(strict_types=1);

namespace App\Application\Catalog\Ports;

use App\Application\Catalog\TimeBlockRecord;
use App\Domain\Shared\TenantId;

/**
 * Publica eventos de bloqueo de silla (RF-27, T-203).
 */
interface TimeBlockEventPublisher
{
    public function chairBlocked(TenantId $tenantId, int $barberId, TimeBlockRecord $block, string $action): void;
}
