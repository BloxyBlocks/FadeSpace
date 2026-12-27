<?php

declare(strict_types=1);

use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\DisplayDevice;
use App\Infrastructure\Realtime\DisplayDeviceTokens;

/**
 * Autorización de canales privados de Reverb (T-202, T-204, RN-29).
 */
beforeEach(function (): void {
    configureReverbChannelAuth();

    $this->tenant = createBookingTenant('realtime-auth.fadespace.test');

    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Admin Realtime',
        'phone' => '+573000000801',
        'email' => 'admin@realtime-auth.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Realtime',
        'phone' => '+573000000802',
    ]);

    $this->otherBarber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Alterno',
        'phone' => '+573000000803',
    ]);

    $this->adminToken = $this->loginAsStaff($this->tenant->domain, '+573000000801');
    $this->barberToken = $this->loginAsStaff($this->tenant->domain, '+573000000802');

    [$this->customer, $this->customerToken] = createCustomerToken($this->tenant, [
        'phone' => '+573006660801',
    ]);

    $this->displayToken = app(DisplayDeviceTokens::class)->issue(
        TenantId::fromString($this->tenant->id),
        'TV Sala',
    );

    $this->channel = fn (string $name): string => 'private-tenant.'.$this->tenant->id.'.'.$name;

    $this->authorizeChannel = function (string $channel, array $headers = []): Illuminate\Testing\TestResponse {
        return $this->withTenantHost($this->tenant->domain)
            ->withHeaders($headers)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => $channel,
            ]);
    };
});

it('permite al administrador suscribirse a los canales de su tenant', function (): void {
    $headers = ['Authorization' => 'Bearer '.$this->adminToken];

    foreach ([
        ($this->channel)('admin'),
        ($this->channel)('queue'),
        ($this->channel)('barber.'.$this->barber->id),
        ($this->channel)('availability.'.$this->barber->id),
    ] as $channel) {
        ($this->authorizeChannel)($channel, $headers)
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }
});

it('limita al barbero a su propio canal y a la fila', function (): void {
    $headers = ['Authorization' => 'Bearer '.$this->barberToken];

    ($this->authorizeChannel)(($this->channel)('barber.'.$this->barber->id), $headers)->assertOk();
    ($this->authorizeChannel)(($this->channel)('availability.'.$this->barber->id), $headers)->assertOk();
    ($this->authorizeChannel)(($this->channel)('queue'), $headers)->assertOk();

    ($this->authorizeChannel)(($this->channel)('admin'), $headers)
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    ($this->authorizeChannel)(($this->channel)('barber.'.$this->otherBarber->id), $headers)
        ->assertForbidden();

    // La disponibilidad es información pública del tenant para cualquier
    // barbero activo, igual que para un cliente autenticado.
    ($this->authorizeChannel)(($this->channel)('availability.'.$this->otherBarber->id), $headers)
        ->assertOk();
});

it('permite al cliente con token de reserva ver la fila y la disponibilidad', function (): void {
    $headers = ['Authorization' => 'Bearer '.$this->customerToken];

    ($this->authorizeChannel)(($this->channel)('queue'), $headers)
        ->assertOk()
        ->assertJsonStructure(['auth']);

    ($this->authorizeChannel)(($this->channel)('availability.'.$this->barber->id), $headers)
        ->assertOk();

    ($this->authorizeChannel)(($this->channel)('admin'), $headers)->assertForbidden();
    ($this->authorizeChannel)(($this->channel)('barber.'.$this->barber->id), $headers)->assertForbidden();
});

it('rechaza tokens de cliente sin la habilidad customer:booking', function (): void {
    $token = $this->customer->createToken('sin-habilidad', ['other:ability'])->plainTextToken;
    $headers = ['Authorization' => 'Bearer '.$token];

    ($this->authorizeChannel)(($this->channel)('queue'), $headers)->assertForbidden();
    ($this->authorizeChannel)(($this->channel)('availability.'.$this->barber->id), $headers)->assertForbidden();
});

it('rechaza clientes anonimizados aunque conserven un token vigente', function (): void {
    $this->customer->forceFill(['anonymized_at' => now()])->save();
    $headers = ['Authorization' => 'Bearer '.$this->customerToken];

    ($this->authorizeChannel)(($this->channel)('queue'), $headers)->assertForbidden();
    ($this->authorizeChannel)(($this->channel)('availability.'.$this->barber->id), $headers)->assertForbidden();
});

it('permite al display token solo el canal de fila y nunca canales de personal', function (): void {
    $headers = ['X-Display-Token' => $this->displayToken];

    ($this->authorizeChannel)(($this->channel)('queue'), $headers)
        ->assertOk()
        ->assertJsonStructure(['auth']);

    ($this->authorizeChannel)(($this->channel)('admin'), $headers)->assertForbidden();
    ($this->authorizeChannel)(($this->channel)('barber.'.$this->barber->id), $headers)->assertForbidden();
    ($this->authorizeChannel)(($this->channel)('availability.'.$this->barber->id), $headers)->assertForbidden();

    $this->flushHeaders();

    ($this->authorizeChannel)(
        ($this->channel)('queue'),
        ['Authorization' => 'Bearer '.$this->displayToken],
    )->assertOk();

    $this->flushHeaders();

    ($this->authorizeChannel)(
        ($this->channel)('queue'),
        ['X-Display-Token' => $this->displayToken],
    )->assertOk();
});

it('rechaza un display token revocado', function (): void {
    $tokens = app(DisplayDeviceTokens::class);
    $deviceId = (int) DisplayDevice::query()->value('id');

    expect($tokens->revoke($deviceId, $this->tenant->id))->toBeTrue();

    ($this->authorizeChannel)(
        ($this->channel)('queue'),
        ['X-Display-Token' => $this->displayToken],
    )->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('rechaza un display token emitido para otro tenant', function (): void {
    $other = createTenant(['domain' => 'otro-realtime.fadespace.test']);
    setTenantContext($other);

    $foreignToken = app(DisplayDeviceTokens::class)->issue(
        TenantId::fromString($other->id),
        'TV Ajena',
    );

    ($this->authorizeChannel)(
        ($this->channel)('queue'),
        ['X-Display-Token' => $foreignToken],
    )->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('rechaza tokens de personal o cliente pertenecientes a otro tenant', function (): void {
    $other = createBookingTenant('otro-auth.fadespace.test');

    $foreignAdmin = createTenantUser($other, [
        'name' => 'Admin Ajeno',
        'phone' => '+573000000811',
        'email' => 'admin@otro-auth.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $foreignStaffToken = $this->loginAsStaff($other->domain, '+573000000811');
    [, $foreignCustomerToken] = createCustomerToken($other, ['phone' => '+573006660811']);

    ($this->authorizeChannel)(
        ($this->channel)('admin'),
        ['Authorization' => 'Bearer '.$foreignStaffToken],
    )->assertForbidden();

    ($this->authorizeChannel)(
        ($this->channel)('queue'),
        ['Authorization' => 'Bearer '.$foreignCustomerToken],
    )->assertForbidden();

    expect($foreignAdmin->tenant_id)->toBe($other->id);
});

it('rechaza canales de barbero o disponibilidad de un barbero ajeno o inexistente', function (): void {
    $headers = ['Authorization' => 'Bearer '.$this->adminToken];

    ($this->authorizeChannel)(($this->channel)('availability.'.$this->admin->id), $headers)
        ->assertForbidden();

    ($this->authorizeChannel)(($this->channel)('availability.999999'), $headers)
        ->assertForbidden();

    ($this->authorizeChannel)(($this->channel)('barber.999999'), $headers)
        ->assertForbidden();

    $inactive = createBookingBarber($this->tenant, [
        'name' => 'Barbero Inactivo',
        'phone' => '+573000000812',
        'is_active' => false,
    ]);

    ($this->authorizeChannel)(($this->channel)('availability.'.$inactive->id), $headers)
        ->assertForbidden();

    ($this->authorizeChannel)(($this->channel)('barber.'.$inactive->id), $headers)
        ->assertForbidden();
});

it('rechaza la autenticación de canal sin principal o con un canal desconocido', function (): void {
    ($this->authorizeChannel)(($this->channel)('queue'))
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    ($this->authorizeChannel)(
        'private-tenant.'.$this->tenant->id.'.desconocido',
        ['Authorization' => 'Bearer '.$this->adminToken],
    )->assertForbidden();
});

it('autoriza el canal de usuario solo para el propio usuario autenticado', function (): void {
    $headers = ['Authorization' => 'Bearer '.$this->adminToken];

    ($this->authorizeChannel)('private-App.Models.User.'.$this->admin->id, $headers)->assertOk();
    ($this->authorizeChannel)('private-App.Models.User.'.$this->barber->id, $headers)->assertForbidden();
});
