<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token Sanctum que resuelve a su dueño sin el scope de tenant.
 *
 * La autenticación debe poder leer el token de un tenant distinto para que
 * `EnsureStaffToken` responda `403 TENANT_MISMATCH` (ADR-002). El aislamiento
 * se restablece de inmediato: cualquier consulta de negocio sigue limitada por
 * `TenantScope`.
 */
final class TenantAwarePersonalAccessToken extends PersonalAccessToken
{
    /**
     * @var string
     */
    protected $table = 'personal_access_tokens';

    /**
     * @return MorphTo<Model, $this>
     */
    public function tokenable(): MorphTo
    {
        $relation = $this->morphTo('tokenable');
        $relation->getQuery()->withoutGlobalScopes();

        return $relation;
    }
}
