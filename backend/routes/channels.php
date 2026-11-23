<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id): bool {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('tenant.{tenantId}.admin', function (User $user, string $tenantId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessAdmin($user, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.barber.{barberId}', function (User $user, string $tenantId, string $barberId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessBarber($user, $tenantId, (int) $barberId);
});

Broadcast::channel('tenant.{tenantId}.queue', function (User $user, string $tenantId): bool {
    return app(TenantChannelAuthorizer::class)->canAccessQueue($user, $tenantId);
});
