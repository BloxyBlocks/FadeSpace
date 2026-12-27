<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Application\Catalog\Events\ChairBlocked;
use App\Application\Catalog\Ports\TimeBlockEventPublisher;
use App\Application\Catalog\TimeBlockRecord;
use App\Domain\Shared\TenantId;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Despacha los eventos de bloqueo de silla a Laravel (RF-27, T-203).
 */
final readonly class LaravelTimeBlockEventPublisher implements TimeBlockEventPublisher
{
    public function __construct(private Dispatcher $events)
    {
    }

    public function chairBlocked(TenantId $tenantId, int $barberId, TimeBlockRecord $block, string $action): void
    {
        $this->events->dispatch(new ChairBlocked($tenantId, $barberId, $block, $action));
    }
}
