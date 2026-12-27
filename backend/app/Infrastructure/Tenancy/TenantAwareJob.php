<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Domain\Shared\TenantId;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Base de los jobs que operan sobre datos de un tenant (C-03).
 *
 * El identificador viaja serializado con el job; al ejecutarse se restaura el
 * contexto y se libera al terminar para no contaminar el siguiente job del
 * mismo *worker*. La implementación concreta va en `handleForTenant()`.
 */
abstract class TenantAwareJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly string $tenantId)
    {
    }

    final public function handle(TenantContext $context): void
    {
        $context->set(TenantId::fromString($this->tenantId));

        try {
            $this->handleForTenant();
        } finally {
            $context->forget();
        }
    }

    abstract protected function handleForTenant(): void;
}
