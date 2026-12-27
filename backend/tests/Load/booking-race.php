<?php

declare(strict_types=1);

/**
 * Carrera de concurrencia real contra la API HTTP (RNF-03, C-05, ESC-04, T-141/T-172).
 *
 * Crea un tenant de carrera con 50 clientes/tokens y dispara 50 confirmaciones
 * simultáneas sobre la misma franja usando curl_multi. Exige MySQL/Redis reales
 * (no SQLite) y un servidor HTTP sirviendo la aplicación.
 *
 * Uso (desde backend/):
 *   php tests/Load/booking-race.php --base-url=http://127.0.0.1:8000 \
 *     --output=../docs/status/evidence/E-07/concurrency-race.json
 *
 * Salida: JSON con conteo de estados HTTP, errores, citas creadas en la base y
 * result=OK solo si se obtuvo exactamente 1 × 201, 49 × 409 y 1 cita.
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['base-url:', 'output:']);

if ($options === false) {
    fwrite(STDERR, "[booking-race] ERROR: no se pudieron leer las opciones.\n");
    exit(1);
}

$baseUrlOption = $options['base-url'] ?? null;
$outputOption = $options['output'] ?? null;
$baseUrl = rtrim(
    is_string($baseUrlOption) && $baseUrlOption !== '' ? $baseUrlOption : 'http://127.0.0.1:8000',
    '/',
);
$output = is_string($outputOption) && $outputOption !== '' ? $outputOption : null;
$raceSize = 50;

if (config('database.default') === 'sqlite') {
    fwrite(STDERR, "[booking-race] ERROR: la carrera real requiere MySQL/Redis, no SQLite.\n");
    exit(1);
}

if (! extension_loaded('curl')) {
    fwrite(STDERR, "[booking-race] ERROR: la extensión curl de PHP es obligatoria.\n");
    exit(1);
}

$timezone = new DateTimeZone('America/Bogota');
$date = (new DateTimeImmutable('now', $timezone))->modify('+7 days');
$localDate = $date->format('Y-m-d');
$weekday = (int) $date->format('w');
$start = $date->setTime(10, 0)->format('c');
$runId = gmdate('YmdHis').'-'.bin2hex(random_bytes(3));
$domain = "race-{$runId}.fadespace.test";

$businessHours = [];

for ($day = 0; $day <= 6; $day++) {
    $businessHours[] = [
        'weekday' => $day,
        'is_open' => true,
        'opens_at' => '08:00',
        'closes_at' => '20:00',
    ];
}

$settings = TenantSettings::fromArray([
    'timezone' => 'America/Bogota',
    'slot_grid_minutes' => 15,
    'min_advance_minutes' => 30,
    'max_advance_days' => 30,
    'business_hours' => $businessHours,
]);

config(['hashing.bcrypt.rounds' => 4]);

/** @var TenantContext $context */
$context = app(TenantContext::class);

$tenant = Tenant::query()->create([
    'domain' => $domain,
    'business_name' => 'Carrera FadeSpace',
    'subscription_plan' => Plan::ProBarbershop->value,
    'status' => TenantStatus::Active->value,
    'settings' => $settings->toArray(),
]);

$context->set(TenantId::fromString($tenant->id));

try {
    $barber = User::query()->create([
        'name' => 'Barbero Carrera',
        'phone' => '+573100009999',
        'email' => null,
        'password' => Hash::make('RaceTest123!'),
        'role' => Role::Barber->value,
        'commission_type' => CommissionType::Percentage->value,
        'commission_rate' => '40.00',
        'is_active' => true,
    ]);

    $service = Service::query()->create([
        'name' => 'Corte Carrera',
        'price' => '25000.00',
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'is_active' => true,
    ]);

    BarberSchedule::query()->create([
        'barber_id' => $barber->id,
        'weekday' => $weekday,
        'start_time' => '08:00:00',
        'end_time' => '20:00:00',
    ]);

    $tokens = [];

    for ($index = 1; $index <= $raceSize; $index++) {
        $customer = Customer::query()->create([
            'name' => sprintf('Cliente Carrera %02d', $index),
            'phone' => sprintf('+5733%08d', $index),
            'visits_count' => 0,
            'whatsapp_opt_in' => false,
        ]);

        $tokens[] = $customer->createToken('race-f1', ['customer:booking'])->plainTextToken;
    }
} finally {
    $context->forget();
}

$payload = json_encode([
    'barber_id' => $barber->id,
    'service_ids' => [$service->id],
    'start' => $start,
], JSON_THROW_ON_ERROR);

$multi = curl_multi_init();
$handles = [];
$errors = [];

for ($index = 0; $index < $raceSize; $index++) {
    $handle = curl_init("{$baseUrl}/api/v1/public/appointments");

    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Host: '.$domain,
            'Authorization: Bearer '.$tokens[$index],
            'Content-Type: application/json',
            'Accept: application/json',
            'Idempotency-Key: race-'.$index.'-'.$runId,
        ],
    ]);

    curl_multi_add_handle($multi, $handle);
    $handles[$index] = $handle;
}

$startedAt = microtime(true);

do {
    $status = curl_multi_exec($multi, $active);

    if ($active > 0) {
        curl_multi_select($multi, 1.0);
    }
} while ($active > 0 && $status === CURLM_OK);

$elapsedMs = (microtime(true) - $startedAt) * 1000;
$statuses = [];
$codes = [];

foreach ($handles as $index => $handle) {
    $httpCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $body = (string) curl_multi_getcontent($handle);
    $error = curl_error($handle);

    if ($error !== '') {
        $errors[] = ['request' => $index, 'error' => $error];
    }

    $statuses[] = $httpCode;
    $decoded = json_decode($body, true);
    $codes[$httpCode][] = is_array($decoded) ? ($decoded['code'] ?? $decoded['data']['status'] ?? null) : null;

    curl_multi_remove_handle($multi, $handle);
    curl_close($handle);
}

curl_multi_close($multi);

$counts = array_count_values($statuses);
ksort($counts);
$appointmentsInDb = (int) DB::table('appointments')->where('tenant_id', $tenant->id)->count();
$created = 0;
$conflicts = 0;

foreach ($statuses as $statusCode) {
    if ($statusCode === 201) {
        $created++;
    } elseif ($statusCode === 409) {
        $conflicts++;
    }
}

$ok = $created === 1 && $conflicts === $raceSize - 1 && $appointmentsInDb === 1 && $errors === [];

$result = [
    'scenario' => 'ESC-04 concurrency race (50 simultaneous confirmations, same slot)',
    'executed_at' => gmdate('c'),
    'run_id' => $runId,
    'tenant_domain' => $domain,
    'date' => $localDate,
    'slot_start' => $start,
    'base_url' => $baseUrl,
    'requests' => $raceSize,
    'status_counts' => array_combine(
        array_map(static fn (int $code): string => (string) $code, array_keys($counts)),
        array_values($counts),
    ),
    'response_codes' => $codes,
    'transport_errors' => $errors,
    'appointments_in_db' => $appointmentsInDb,
    'elapsed_ms' => round($elapsedMs, 1),
    'result' => $ok ? 'OK' : 'FAIL',
];

$json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;

if ($output !== null) {
    $directory = dirname($output);

    if ($directory !== '' && $directory !== '.' && ! is_dir($directory)) {
        mkdir($directory, 0775, true);
    }

    file_put_contents($output, $json);
}

fwrite(STDERR, sprintf(
    "[booking-race] %s: status_counts=%s appointments=%d elapsed_ms=%.1f\n",
    $result['result'],
    json_encode($result['status_counts'], JSON_THROW_ON_ERROR),
    $appointmentsInDb,
    $elapsedMs,
));

echo $json;

exit($ok ? 0 : 1);
