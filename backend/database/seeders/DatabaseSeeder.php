<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use App\Infrastructure\Tenancy\TenantScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Tenant de demostración para desarrollo local (C-15).
     */
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['domain' => 'demo.fadespace.test'],
            [
                'business_name' => 'FadeSpace Demo',
                'subscription_plan' => Plan::ProBarbershop->value,
                'status' => TenantStatus::Active->value,
                'settings' => TenantSettings::defaults()->toArray(),
            ],
        );

        if (User::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->exists()) {
            return;
        }

        app(TenantContext::class)->set(TenantId::fromString($tenant->id));

        User::factory()->admin()->create([
            'name' => 'Administrador Demo',
            'phone' => '+573001234567',
            'email' => 'admin@fadespace.test',
            'password' => Hash::make('FadeSpace123!'),
        ]);

        app(TenantContext::class)->forget();
    }
}
