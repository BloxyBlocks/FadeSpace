<?php

declare(strict_types=1);

/**
 * Siembra datos de carga F1 (RNF-02, T-171) en una base de pruebas dedicada.
 *
 * Crea N tenants (200 por defecto), cada uno con 1 barbero, 1 servicio de 30 min,
 * horario abierto todos los días 08:00–20:00, 1 cliente con token Sanctum de
 * reserva y una lista de franjas no solapadas (cada 30 min de 09:00 a 19:30)
 * para la fecha de carga. Escribe un fixture JSON que consumen los scripts k6
 * y el script de carrera de concurrencia.
 *
 * Uso (desde backend/):
 *   php tests/Load/seed-load-data.php --fresh --tenants=200 \
 *     --output=tests/Load/load-fixture.json
 *
 * --fresh ejecuta `migrate:fresh --force` (prohibido en APP_ENV=production).
 * La base debe ser MySQL/Redis reales para que la prueba de carga y la carrera
 * de concurrencia sean representativas.
 */

use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Role;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;
use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['tenants:', 'date:', 'output:', 'prefix:', 'fresh']);

if ($options === false) {
    fwrite(STDERR, "[load-seed] ERROR: no se pudieron leer las opciones.\n");
    exit(1);
}

$tenantsOption = $options['tenants'] ?? null;
$dateOption = $options['date'] ?? null;
$prefixOption = $options['prefix'] ?? null;
$outputOption = $options['output'] ?? null;
$tenantCount = (int) (is_string($tenantsOption) && $tenantsOption !== '' ? $tenantsOption : '200');
$prefix = is_string($prefixOption) && $prefixOption !== '' ? $prefixOption : 'load';
$output = is_string($outputOption) && $outputOption !== ''
    ? $outputOption
    : 'tests/Load/load-fixture.json';
$fresh = array_key_exists('fresh', $options);

$timezone = new DateTimeZone('America/Bogota');
$date = is_string($dateOption) && $dateOption !== ''
    ? $dateOption
    : (new DateTimeImmutable('now', $timezone))->modify('+7 days')->format('Y-m-d');

if ($tenantCount < 1 || $tenantCount > 1000) {
    fwrite(STDERR, "[load-seed] ERROR: --tenants debe estar entre 1 y 1000.\n");
    exit(1);
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
    fwrite(STDERR, "[load-seed] ERROR: --date debe usar YYYY-MM-DD.\n");
    exit(1);
}

if (preg_match('/^[a-z0-9-]+$/', $prefix) !== 1) {
    fwrite(STDERR, "[load-seed] ERROR: --prefix solo admite minúsculas, números y guiones.\n");
    exit(1);
}

if ($fresh) {
    if (config('app.env') === 'production') {
        fwrite(STDERR, "[load-seed] ERROR: --fresh está prohibido con APP_ENV=production.\n");
        exit(1);
    }

    if (config('database.default') === 'sqlite') {
        fwrite(STDERR, "[load-seed] ERROR: las pruebas de carga F1 requieren MySQL, no SQLite.\n");
        exit(1);
    }

    Artisan::call('migrate:fresh', ['--force' => true]);
    fwrite(STDERR, Artisan::output());
}

config(['hashing.bcrypt.rounds' => 4]);

$businessHours = [];

for ($weekday = 0; $weekday <= 6; $weekday++) {
    $businessHours[] = [
        'weekday' => $weekday,
        'is_open' => true,
        'opens_at' => '08:00',
        'closes_at' => '20:00',
    ];
}

$settings = TenantSettings::fromArray([
    'timezone' => 'America/Bogota',
    'currency' => 'COP',
    'locale' => 'es_CO',
    'slot_grid_minutes' => 15,
    'min_advance_minutes' => 30,
    'max_advance_days' => 30,
    'business_hours' => $businessHours,
]);

/** @var TenantContext $context */
$context = app(TenantContext::class);

$slots = [];
$slotStart = new DateTimeImmutable($date.' 09:00:00', $timezone);

for ($index = 0; $index < 22; $index++) {
    // Servicio de 30 min sin buffer: las franjas de confirmación no deben solaparse.
    $slots[] = $slotStart->modify(sprintf('+%d minutes', $index * 30))->format('c');
}

$tenants = [];
$startedAt = microtime(true);

fwrite(STDERR, sprintf(
    "[load-seed] Sembrando %d tenants para %s (%s) en conexión %s/%s...\n",
    $tenantCount,
    $date,
    $timezone->getName(),
    config('database.default'),
    config('database.connections.'.config('database.default').'.database'),
));

for ($index = 1; $index <= $tenantCount; $index++) {
    $domain = sprintf('%s-%03d.fadespace.test', $prefix, $index);

    if (Tenant::query()->where('domain', $domain)->exists()) {
        fwrite(STDERR, "[load-seed] ERROR: el dominio $domain ya existe; usa --fresh sobre una base de pruebas.\n");
        exit(1);
    }

    $tenant = Tenant::query()->create([
        'domain' => $domain,
        'business_name' => sprintf('Carga FadeSpace %03d', $index),
        'subscription_plan' => Plan::ProBarbershop->value,
        'status' => TenantStatus::Active->value,
        'settings' => $settings->toArray(),
    ]);

    $context->set(TenantId::fromString($tenant->id));

    try {
        $barber = User::query()->create([
            'name' => sprintf('Barbero Carga %03d', $index),
            'phone' => sprintf('+5731%08d', $index),
            'email' => null,
            'password' => Hash::make('LoadTest123!'),
            'role' => Role::Barber->value,
            'commission_type' => CommissionType::Percentage->value,
            'commission_rate' => '40.00',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'name' => 'Corte Carga',
            'price' => '25000.00',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'is_active' => true,
        ]);

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            BarberSchedule::query()->create([
                'barber_id' => $barber->id,
                'weekday' => $weekday,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
            ]);
        }

        $customer = Customer::query()->create([
            'name' => sprintf('Cliente Carga %03d', $index),
            'phone' => sprintf('+5732%08d', $index),
            'visits_count' => 0,
            'whatsapp_opt_in' => false,
        ]);

        $token = $customer->createToken('load-f1', ['customer:booking'])->plainTextToken;

        $tenants[] = [
            'domain' => $domain,
            'tenant_id' => $tenant->id,
            'barber_id' => $barber->id,
            'service_id' => $service->id,
            'customer_id' => $customer->id,
            'customer_token' => $token,
        ];
    } finally {
        $context->forget();
    }
}

$fixture = [
    'generated_at' => gmdate('c'),
    'date' => $date,
    'timezone' => $timezone->getName(),
    'slot_grid_minutes' => 15,
    'slots' => $slots,
    'tenants' => $tenants,
];

$directory = dirname($output);

if ($directory !== '' && $directory !== '.' && ! is_dir($directory)) {
    mkdir($directory, 0775, true);
}

$encoded = json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
file_put_contents($output, $encoded.PHP_EOL);

fwrite(STDERR, sprintf(
    "[load-seed] Listo: %d tenants, %d franjas, archivo %s (%d bytes) en %.2f s.\n",
    count($tenants),
    count($slots),
    $output,
    strlen($encoded),
    microtime(true) - $startedAt,
));

printf(
    "tenants=%d\nslots=%d\ndate=%s\nfixture=%s\n",
    count($tenants),
    count($slots),
    $date,
    $output,
);
