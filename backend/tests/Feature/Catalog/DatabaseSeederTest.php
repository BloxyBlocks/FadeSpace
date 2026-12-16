<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;

it('siembra datos de demostración de forma idempotente', function (): void {
    $this->seed();
    $this->seed();

    expect(Tenant::query()->count())->toBe(1)
        ->and(User::query()->withoutGlobalScopes()->count())->toBe(4)
        ->and(User::query()->withoutGlobalScopes()->where('role', 'admin')->count())->toBe(1)
        ->and(User::query()->withoutGlobalScopes()->where('role', 'barber')->count())->toBe(3)
        ->and(Service::query()->withoutGlobalScopes()->count())->toBe(4)
        ->and(BarberSchedule::query()->withoutGlobalScopes()->count())->toBe(36);

    $commissionTypes = User::query()
        ->withoutGlobalScopes()
        ->where('role', 'barber')
        ->pluck('commission_type')
        ->unique()
        ->values()
        ->all();

    expect($commissionTypes)->toHaveCount(3)
        ->and(Service::query()->withoutGlobalScopes()->where('is_active', true)->count())->toBe(4);
});
