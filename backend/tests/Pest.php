<?php

declare(strict_types=1);

use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\MutableClock;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Integration');

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function createTenant(array $attributes = []): Tenant
{
    return Tenant::factory()->create($attributes);
}

function setTenantContext(Tenant $tenant): void
{
    $id = TenantId::fromString($tenant->id);
    $record = app(TenantStore::class)->findById($id);

    app(TenantContext::class)->set($id, $record);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createTenantUser(Tenant $tenant, array $attributes = []): User
{
    setTenantContext($tenant);

    return User::factory()->create($attributes);
}

/**
 * Congela la hora lógica de la aplicación y de Carbon.
 */
function freezeClock(string $at = '2026-12-01T00:00:00+00:00'): MutableClock
{
    $clock = new MutableClock(new DateTimeImmutable($at));
    app()->instance(App\Domain\Shared\Clock::class, $clock);

    return $clock;
}

/**
 * Tenant con la configuración por defecto lista para reservar.
 *
 * @param  array<string, mixed>  $settings
 */
function createBookingTenant(
    string $domain = 'reservas.fadespace.test',
    array $settings = [],
): Tenant {
    $defaults = App\Domain\Tenancy\TenantSettings::defaults()->toArray();

    return createTenant([
        'domain' => $domain,
        'subscription_plan' => 'pro_barbershop',
        'settings' => array_replace($defaults, $settings),
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createBookingBarber(Tenant $tenant, array $attributes = []): User
{
    return createTenantUser($tenant, array_merge([
        'name' => 'Barbero Reservas',
        'phone' => '+573000000901',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
        'is_active' => true,
    ], $attributes));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createBookingService(Tenant $tenant, array $attributes = []): Service
{
    setTenantContext($tenant);

    return Service::query()->create(array_merge([
        'name' => 'Corte clásico',
        'price' => '25000.00',
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'is_active' => true,
    ], $attributes));
}

function scheduleBarber(
    Tenant $tenant,
    User $barber,
    int $weekday,
    string $start = '09:00',
    string $end = '12:00',
): BarberSchedule {
    setTenantContext($tenant);

    return BarberSchedule::query()->create([
        'barber_id' => $barber->id,
        'weekday' => $weekday,
        'start_time' => $start.':00',
        'end_time' => $end.':00',
    ]);
}

/**
 * Crea un cliente con token Sanctum de reserva.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{Customer, string}
 */
function createCustomerToken(Tenant $tenant, array $attributes = []): array
{
    setTenantContext($tenant);

    $customer = Customer::factory()->create(array_merge([
        'name' => 'Cliente Reservas',
        'phone' => '+573000001001',
        'opt_in_at' => now(),
        'whatsapp_opt_in' => false,
    ], $attributes));

    $token = $customer->createToken('phpunit', ['customer:booking']);

    return [$customer, $token->plainTextToken];
}
