<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Infrastructure\Persistence\Eloquent\Models\User;

/**
 * Autorización centralizada de canales de Reverb (C-03, T-202).
 *
 * Todo canal de negocio incluye el tenant y la comprobación es *fail-closed*:
 * un usuario de otro tenant nunca obtiene acceso.
 */
final readonly class TenantChannelAuthorizer
{
    public function canAccessTenant(User $user, string $tenantId): bool
    {
        return $user->is_active && $user->tenant_id === $tenantId;
    }

    public function canAccessAdmin(User $user, string $tenantId): bool
    {
        return $this->canAccessTenant($user, $tenantId) && $user->isAdmin();
    }

    public function canAccessBarber(User $user, string $tenantId, int $barberId): bool
    {
        return $this->canAccessTenant($user, $tenantId)
            && ($user->isAdmin() || (int) $user->id === $barberId);
    }

    public function canAccessQueue(User $user, string $tenantId): bool
    {
        return $this->canAccessTenant($user, $tenantId);
    }
}
