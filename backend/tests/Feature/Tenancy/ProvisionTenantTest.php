<?php

declare(strict_types=1);

use App\Application\Tenancy\ProvisionTenant;
use App\Application\Tenancy\ProvisionTenantInput;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

it('provisiona un tenant con su administrador y configuración por defecto', function (): void {
    $result = app(ProvisionTenant::class)->handle(new ProvisionTenantInput(
        domain: TenantDomain::fromString('demo.fadespace.test'),
        businessName: 'FadeSpace Demo',
        plan: Plan::FreeChair,
        settings: TenantSettings::defaults(),
        adminName: 'Ana Admin',
        adminPhone: PhoneNumber::fromString('3001234567'),
        adminPassword: 'ClaveSegura123',
        adminEmail: 'ana@fadespace.test',
    ));

    expect($result->tenant->domain->value())->toBe('demo.fadespace.test')
        ->and($result->tenant->plan)->toBe(Plan::FreeChair)
        ->and($result->admin->role->value)->toBe('admin')
        ->and($result->admin->phone)->toBe('+573001234567')
        ->and(Hash::check('ClaveSegura123', $result->admin->passwordHash))->toBeTrue();

    $this->assertDatabaseHas('tenants', [
        'id' => $result->tenant->id->value(),
        'domain' => 'demo.fadespace.test',
        'subscription_plan' => 'free_chair',
        'status' => 'active',
    ]);

    $this->assertDatabaseHas('users', [
        'tenant_id' => $result->tenant->id->value(),
        'phone' => '+573001234567',
        'role' => 'admin',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $result->tenant->id->value(),
        'action' => 'tenant.created',
    ]);
});

it('rechaza dominios duplicados', function (): void {
    $provision = app(ProvisionTenant::class);

    $input = fn (): ProvisionTenantInput => new ProvisionTenantInput(
        domain: TenantDomain::fromString('repetido.fadespace.test'),
        businessName: 'Repetido',
        plan: Plan::FreeChair,
        settings: TenantSettings::defaults(),
        adminName: 'Admin',
        adminPhone: PhoneNumber::fromString('3001234567'),
        adminPassword: 'ClaveSegura123',
    );

    $provision->handle($input());

    expect(fn () => $provision->handle($input()))
        ->toThrow(App\Domain\Shared\DomainException::class);
});

it('rechaza una contraseña débil sin crear el tenant', function (): void {
    expect(fn () => app(ProvisionTenant::class)->handle(new ProvisionTenantInput(
        domain: TenantDomain::fromString('debil.fadespace.test'),
        businessName: 'Débil',
        plan: Plan::FreeChair,
        settings: TenantSettings::defaults(),
        adminName: 'Admin',
        adminPhone: PhoneNumber::fromString('3001234567'),
        adminPassword: 'corta',
    )))->toThrow(App\Domain\Shared\DomainException::class);

    $this->assertDatabaseMissing('tenants', ['domain' => 'debil.fadespace.test']);
});

it('crea un tenant desde el comando tenant:create', function (): void {
    $exitCode = Artisan::call('tenant:create', [
        '--domain' => 'cli.fadespace.test',
        '--name' => 'CLI Barber',
        '--plan' => 'pro_barbershop',
        '--admin-name' => 'Admin CLI',
        '--admin-phone' => '+573009998877',
        '--admin-password' => 'ClaveSegura123',
    ]);

    expect($exitCode)->toBe(0);

    $this->assertDatabaseHas('tenants', [
        'domain' => 'cli.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);
    $this->assertDatabaseHas('users', ['phone' => '+573009998877', 'role' => 'admin']);
});
