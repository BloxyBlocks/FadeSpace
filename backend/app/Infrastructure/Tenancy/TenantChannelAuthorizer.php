<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Application\Identity\Ports\StaffStore;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Realtime\DisplayPrincipal;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Autorización centralizada de canales de Reverb (C-03, T-202/T-204).
 *
 * Todo canal de negocio incluye el tenant y la comprobación es *fail-closed*:
 * un principal de otro tenant, un token sin la habilidad requerida, un cliente
 * anonimizado o un display token revocado nunca obtienen acceso.
 */
final readonly class TenantChannelAuthorizer
{
    public function __construct(private StaffStore $staff)
    {
    }

    public function canAccessTenant(Authenticatable $principal, string $tenantId): bool
    {
        if ($principal instanceof User) {
            return $principal->is_active && $principal->tenant_id === $tenantId;
        }

        if ($principal instanceof Customer) {
            return $principal->anonymized_at === null
                && $principal->tenant_id === $tenantId
                && $principal->tokenCan('customer:booking');
        }

        if ($principal instanceof DisplayPrincipal) {
            return $principal->tenantId === $tenantId;
        }

        return false;
    }

    public function canAccessAdmin(Authenticatable $principal, string $tenantId): bool
    {
        return $principal instanceof User
            && $this->canAccessTenant($principal, $tenantId)
            && $principal->isAdmin();
    }

    public function canAccessBarber(Authenticatable $principal, string $tenantId, int $barberId): bool
    {
        if (! $principal instanceof User || ! $this->canAccessTenant($principal, $tenantId)) {
            return false;
        }

        if (! $principal->isAdmin() && (int) $principal->id !== $barberId) {
            return false;
        }

        return $this->barberBelongsToTenant($barberId, $tenantId);
    }

    /**
     * Canal de fila: staff activo, cliente con token de reserva o pantalla TV
     * con display token vigente del mismo tenant (RN-29).
     */
    public function canAccessQueue(Authenticatable $principal, string $tenantId): bool
    {
        return $this->canAccessTenant($principal, $tenantId);
    }

    /**
     * Canal de disponibilidad: staff activo o cliente con token de reserva del
     * tenant; nunca un display token de TV.
     */
    public function canAccessAvailability(Authenticatable $principal, string $tenantId, int $barberId): bool
    {
        if ($principal instanceof DisplayPrincipal) {
            return false;
        }

        if (! $this->canAccessTenant($principal, $tenantId)) {
            return false;
        }

        return $this->barberBelongsToTenant($barberId, $tenantId);
    }

    private function barberBelongsToTenant(int $barberId, string $tenantId): bool
    {
        $barber = $this->staff->findById($barberId);

        return $barber !== null
            && $barber->tenantId->value() === $tenantId
            && $barber->isBarber()
            && $barber->isActive;
    }
}
