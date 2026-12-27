<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Domain\Tenancy\Exceptions\TenantNotResolved;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope global *fail-closed*: sin tenant en contexto la consulta no devuelve
 * filas de ningún tenant, lanza una excepción (ADR-001).
 */
/**
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            throw new TenantNotResolved(sprintf(
                'La consulta a %s se ejecutó sin tenant resuelto.',
                $model::class,
            ));
        }

        $builder->where($model->qualifyColumn('tenant_id'), $tenantId->value());
    }
}
