<?php

declare(strict_types=1);

namespace App\Application\Catalog\Events;

use App\Application\Catalog\TimeBlockRecord;
use App\Domain\Shared\TenantId;

/**
 * Evento de dominio: se creó o eliminó un bloqueo de silla (RF-27, T-203).
 */
final readonly class ChairBlocked
{
    public const ACTION_CREATED = 'created';

    public const ACTION_DELETED = 'deleted';

    public function __construct(
        public TenantId $tenantId,
        public int $barberId,
        public TimeBlockRecord $block,
        public string $action,
    ) {
    }
}
