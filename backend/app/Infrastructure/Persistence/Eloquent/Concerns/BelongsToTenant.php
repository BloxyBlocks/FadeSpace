<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Concerns;

use App\Domain\Tenancy\Exceptions\TenantNotResolved;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Tenancy\TenantContext;
use App\Infrastructure\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aísla automáticamente todos los modelos de negocio (RN-01, ADR-001).
 *
 * - Toda consulta recibe `where tenant_id = ?`.
 * - Al crear, el `tenant_id` sale del contexto; si no hay contexto se acepta
 *   solo un valor explícito puesto por la capa de aplicación (provisión), ya
 *   que `tenant_id` nunca es *fillable* y por tanto no puede venir del cliente.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $tenantId = $context->id();

            if ($tenantId !== null) {
                $model->setAttribute('tenant_id', $tenantId->value());

                return;
            }

            if ($model->getAttribute('tenant_id') === null) {
                throw new TenantNotResolved(sprintf(
                    'No se puede crear %s sin un tenant resuelto.',
                    $model::class,
                ));
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
