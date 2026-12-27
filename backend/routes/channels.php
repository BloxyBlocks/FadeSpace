<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Canales de tiempo real (RF-27, §8.7, T-202/T-204)
|--------------------------------------------------------------------------
|
| Todos los canales de negocio son privados y llevan el tenant en el nombre.
| La autorización se delega en TenantChannelAuthorizer (fail-closed) y acepta
| personal, clientes con token `customer:booking` y display tokens de TV.
|
*/

Broadcast::channel('App.Models.User.{id}', function (Authenticatable $principal, string $id): bool {
    return $principal instanceof User && (int) $principal->id === (int) $id;
});

Broadcast::channel('tenant.{tenantId}.admin', function (Authenticatable $principal, string $tenantId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessAdmin($principal, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.barber.{barberId}', function (Authenticatable $principal, string $tenantId, string $barberId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessBarber($principal, $tenantId, (int) $barberId);
});

Broadcast::channel('tenant.{tenantId}.queue', function (Authenticatable $principal, string $tenantId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessQueue($principal, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.availability.{barberId}', function (Authenticatable $principal, string $tenantId, string $barberId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessAvailability($principal, $tenantId, (int) $barberId);
});
