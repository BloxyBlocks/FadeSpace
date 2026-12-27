<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

/**
 * Extrae la configuración JSON embebida en el layout de reserva.
 *
 * @return array<string, mixed>
 */
function bookingPageConfig(string $html): array
{
    $matched = preg_match(
        '/<script id="booking-config" type="application\/json">(.*?)<\/script>/s',
        $html,
        $matches,
    );

    if ($matched !== 1 || ! isset($matches[1])) {
        throw new RuntimeException('No se encontró la configuración embebida de la reserva.');
    }

    /** @var array<string, mixed> $config */
    $config = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

    return $config;
}

beforeEach(function (): void {
    $this->clock = freezeClock('2026-12-01T15:00:00+00:00');

    $this->tenant = createBookingTenant('reservas.fadespace.test', [
        'brand' => [
            'primary_color' => '#0F5132',
            'secondary_color' => '#F97316',
            'accent_color' => '#22C55E',
        ],
    ]);
    $this->tenant->update(['business_name' => 'Barbería Central']);

    $this->barber = createBookingBarber($this->tenant, ['name' => 'Andrés Pérez']);
    createBookingBarber($this->tenant, [
        'name' => 'Barbero Inactivo',
        'phone' => '+573000000902',
        'is_active' => false,
    ]);
    $this->service = createBookingService($this->tenant, [
        'name' => 'Corte clásico',
        'price' => '25000.00',
        'duration_minutes' => 30,
    ]);
    createBookingService($this->tenant, [
        'name' => 'Servicio Inactivo',
        'is_active' => false,
    ]);
});

it('renderiza la página de reserva con catálogo activo, tema y configuración embebida', function (): void {
    $response = $this->withTenantHost($this->tenant->domain)
        ->withoutVite()
        ->get('/reservar')
        ->assertOk()
        ->assertSee('lang="es-CO"', false)
        ->assertSee('Barbería Central')
        ->assertSee('Primer disponible')
        ->assertSee('Corte clásico')
        ->assertSee('Andrés Pérez')
        ->assertSee('data-testid="service-'.$this->service->id.'"', false)
        ->assertSee('data-testid="barber-'.$this->barber->id.'"', false)
        ->assertSee('data-testid="barber-auto"', false)
        ->assertSee('--fs-primary:#0F5132', false)
        ->assertSee('--fs-on-primary:#FFFFFF', false)
        ->assertSee('--fs-secondary:#F97316', false)
        ->assertDontSee('Servicio Inactivo')
        ->assertDontSee('Barbero Inactivo')
        ->assertDontSee('wire:', false)
        ->assertDontSee('livewire', false)
        ->assertDontSee('cdn.', false)
        ->assertDontSee('<link rel="stylesheet"', false)
        ->assertDontSee('@vite', false);

    $html = $response->getContent();
    expect($html)->toBeString();

    $config = bookingPageConfig((string) $html);

    expect($config['business_name'])->toBe('Barbería Central')
        ->and($config['domain'])->toBe('reservas.fadespace.test')
        ->and($config['timezone'])->toBe('America/Bogota')
        ->and($config['currency'])->toBe('COP')
        ->and($config['locale'])->toBe('es_CO')
        ->and($config['initials'])->toBe('BC')
        ->and($config['hold_ttl_seconds'])->toBe(180)
        ->and($config['today'])->toBe('2026-12-01')
        ->and($config['max_date'])->toBe('2026-12-31')
        ->and($config['brand']['primary_color'])->toBe('#0F5132')
        ->and($config['brand']['on_primary'])->toBe('#FFFFFF')
        ->and($config['services'])->toHaveCount(1)
        ->and($config['services'][0]['id'])->toBe($this->service->id)
        ->and($config['services'][0]['name'])->toBe('Corte clásico')
        ->and($config['services'][0]['price'])->toBe('25000.00')
        ->and($config['services'][0]['price_label'])->toBe('$ 25.000')
        ->and($config['services'][0]['duration_minutes'])->toBe(30)
        ->and($config['barbers'])->toHaveCount(1)
        ->and($config['barbers'][0])->toBe(['id' => $this->barber->id, 'name' => 'Andrés Pérez']);
});

it('renderiza la página Mi cita con verificación y enlaces de navegación', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->withoutVite()
        ->get('/mi-cita')
        ->assertOk()
        ->assertSee('lang="es-CO"', false)
        ->assertSee('Mi cita')
        ->assertSee('Verifica tu teléfono')
        ->assertSee('data-testid="auth-send-otp"', false)
        ->assertSee('data-testid="auth-name"', false)
        ->assertSee('data-testid="logout"', false)
        ->assertSee('href="http://reservas.fadespace.test/reservar"', false)
        ->assertSee('href="http://reservas.fadespace.test/mi-cita"', false)
        ->assertSee('--fs-primary:#0F5132', false)
        ->assertDontSee('<link rel="stylesheet"', false)
        ->assertDontSee('livewire', false);
});

it('aísla el catálogo y la marca de cada tenant por dominio', function (): void {
    $other = createBookingTenant('otra.fadespace.test', [
        'brand' => [
            'primary_color' => '#7C3AED',
            'secondary_color' => '#0EA5E9',
            'accent_color' => '#F59E0B',
        ],
    ]);
    $other->update(['business_name' => 'Barbería Norte']);
    $otherBarber = createBookingBarber($other, [
        'name' => 'Lucía Gómez',
        'phone' => '+573000000903',
    ]);
    $otherService = createBookingService($other, [
        'name' => 'Afeitado premium',
        'price' => '40000.00',
    ]);

    $own = $this->withTenantHost($this->tenant->domain)->withoutVite()->get('/reservar')->assertOk();
    $ownHtml = (string) $own->getContent();

    expect($ownHtml)->toContain('Barbería Central')
        ->toContain('Corte clásico')
        ->toContain('Andrés Pérez')
        ->not->toContain('Barbería Norte')
        ->not->toContain('Afeitado premium')
        ->not->toContain('Lucía Gómez');

    $foreign = $this->withTenantHost($other->domain)->withoutVite()->get('/reservar')->assertOk();
    $foreignHtml = (string) $foreign->getContent();

    expect($foreignHtml)->toContain('Barbería Norte')
        ->toContain('Afeitado premium')
        ->toContain('Lucía Gómez')
        ->toContain('data-testid="service-'.$otherService->id.'"')
        ->toContain('data-testid="barber-'.$otherBarber->id.'"')
        ->toContain('--fs-primary:#7C3AED')
        ->not->toContain('Barbería Central')
        ->not->toContain('Corte clásico')
        ->not->toContain('Andrés Pérez');

    $config = bookingPageConfig($foreignHtml);
    expect($config['business_name'])->toBe('Barbería Norte')
        ->and($config['services'][0]['price_label'])->toBe('$ 40.000');

    Cache::flush();
});

it('responde 404 para un dominio sin tenant y 403 para un tenant suspendido', function (): void {
    $this->withTenantHost('desconocido.fadespace.test')
        ->withoutVite()
        ->get('/reservar')
        ->assertNotFound()
        ->assertSee('TENANT_NOT_FOUND');

    $suspended = createBookingTenant('suspendido.fadespace.test');
    $suspended->update(['status' => App\Domain\Tenancy\TenantStatus::Suspended->value]);
    Cache::flush();

    $this->withTenantHost('suspendido.fadespace.test')
        ->withoutVite()
        ->get('/reservar')
        ->assertForbidden()
        ->assertSee('TENANT_SUSPENDED');

    $this->withTenantHost('suspendido.fadespace.test')
        ->withoutVite()
        ->get('/mi-cita')
        ->assertForbidden()
        ->assertSee('TENANT_SUSPENDED');
});

it('mantiene el HTML crítico en línea dentro de 14 KB (comprimido)', function (): void {
    $response = $this->withTenantHost($this->tenant->domain)
        ->withoutVite()
        ->get('/reservar')
        ->assertOk();

    $html = (string) $response->getContent();
    $compressed = gzencode($html, 9);

    expect($compressed)->toBeString()
        ->and(strlen((string) $compressed))->toBeLessThanOrEqual(14 * 1024);

    // El presupuesto de los primeros 14 KB de TCP se mide sobre el cuerpo
    // comprimido; el documento crudo también debe permanecer liviano.
    expect(strlen($html))->toBeLessThanOrEqual(40 * 1024);
});

it('calcula el color de texto con contraste AA y formatea moneda distinta de COP', function (): void {
    $light = createBookingTenant('claro.fadespace.test', [
        'currency' => 'USD',
        'brand' => [
            'primary_color' => '#FFD400',
            'secondary_color' => '#101010',
            'accent_color' => '#22C55E',
        ],
    ]);
    $light->update(['business_name' => 'Barbería Sol']);
    $service = createBookingService($light, [
        'name' => 'Corte premium',
        'price' => '25000.50',
    ]);

    $response = $this->withTenantHost($light->domain)
        ->withoutVite()
        ->get('/reservar')
        ->assertOk()
        ->assertSee('--fs-primary:#FFD400', false)
        ->assertSee('--fs-on-primary:#000000', false)
        ->assertSee('--fs-on-secondary:#FFFFFF', false)
        ->assertSee('data-testid="service-'.$service->id.'"', false);

    $config = bookingPageConfig((string) $response->getContent());

    expect($config['currency'])->toBe('USD')
        ->and($config['brand']['on_primary'])->toBe('#000000')
        ->and($config['brand']['on_secondary'])->toBe('#FFFFFF')
        ->and($config['services'][0]['price_label'])->toBe('$ 25.000,50');
});

it('escapa el JSON embebido para no romper el documento', function (): void {
    $tenant = createBookingTenant('escape.fadespace.test');
    $tenant->update(['business_name' => 'Barbería </script><img src=x onerror=1>']);

    $response = $this->withTenantHost($tenant->domain)
        ->withoutVite()
        ->get('/reservar')
        ->assertOk();

    $html = (string) $response->getContent();

    expect($html)->not->toContain('Barbería </script>')
        ->and($html)->toContain('Barbería \u003C/script\u003E');
    expect(substr_count($html, '</script>'))->toBe(1);
});
