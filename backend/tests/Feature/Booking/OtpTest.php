<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('otp.fadespace.test');
    config(['booking.otp.debug' => true]);

    $this->phone = '+573001234567';

    $this->requestOtp = function (array $overrides = []) {
        return $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/public/otp/request', array_merge([
            'name' => 'Ana Pérez',
            'phone' => $this->phone,
            'consent' => true,
            'whatsapp_opt_in' => true,
        ], $overrides));
    };

    $this->verifyOtp = function (string $code, array $overrides = []) {
        return $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/public/otp/verify', array_merge([
            'phone' => $this->phone,
            'code' => $code,
            'device_name' => 'phpunit',
        ], $overrides));
    };
});

it('emite un OTP hasheado y crea al cliente con consentimiento', function (): void {
    $response = ($this->requestOtp)()
        ->assertStatus(202)
        ->assertJsonPath('data.customer.name', 'Ana Pérez')
        ->assertJsonPath('data.customer.phone', $this->phone)
        ->assertJsonPath('data.customer.whatsapp_opt_in', true)
        ->assertJsonPath('data.expires_at', '2026-12-01T00:05:00+00:00')
        ->assertJsonStructure(['data' => ['expires_at', 'customer', 'debug_code']]);

    $code = (string) $response->json('data.debug_code');

    expect($code)->toMatch('/^\d{6}$/');

    $this->assertDatabaseHas('customers', [
        'tenant_id' => $this->tenant->id,
        'phone' => $this->phone,
        'whatsapp_opt_in' => true,
    ]);

    $stored = Cache::get('t:'.$this->tenant->id.':otp:'.$this->phone);

    expect($stored)->toBeArray()
        ->and($stored['hash'])->not->toBe($code)
        ->and($stored['attempts'])->toBe(0);
});

it('verifica el OTP y emite un token de cliente utilizable', function (): void {
    $code = (string) ($this->requestOtp)()->json('data.debug_code');

    $verified = ($this->verifyOtp)($code)
        ->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('customer.phone', $this->phone)
        ->assertJsonStructure(['access_token', 'expires_at', 'customer']);

    $token = (string) $verified->json('access_token');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/public/customer/appointments')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // El código es de un solo uso.
    $this->withoutToken();
    ($this->verifyOtp)($code)
        ->assertStatus(422)
        ->assertJsonPath('code', 'OTP_EXPIRED');
});

it('rechaza códigos incorrectos y bloquea tras agotar intentos', function (): void {
    ($this->requestOtp)()->assertStatus(202);

    foreach (range(1, 4) as $attempt) {
        ($this->verifyOtp)('000000')
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_INVALID');
    }

    ($this->verifyOtp)('000000')
        ->assertStatus(422)
        ->assertJsonPath('code', 'OTP_INVALID');

    ($this->verifyOtp)('000000')
        ->assertStatus(429)
        ->assertJsonPath('code', 'OTP_LOCKED');
});

it('rechaza un OTP vencido', function (): void {
    $code = (string) ($this->requestOtp)()->json('data.debug_code');

    $this->clock->advance('+301 seconds');

    ($this->verifyOtp)($code)
        ->assertStatus(422)
        ->assertJsonPath('code', 'OTP_EXPIRED');
});

it('limita los envíos por teléfono', function (): void {
    config(['booking.otp.phone_limit' => 1]);

    ($this->requestOtp)()->assertStatus(202);

    ($this->requestOtp)()
        ->assertStatus(429)
        ->assertJsonPath('code', 'OTP_RATE_LIMITED');
});

it('limita los envíos por IP', function (): void {
    config(['booking.otp.ip_limit' => 1]);

    ($this->requestOtp)()->assertStatus(202);

    ($this->requestOtp)(['phone' => '+573009998877'])
        ->assertStatus(429)
        ->assertJsonPath('code', 'OTP_RATE_LIMITED');
});

it('exige consentimiento y un teléfono válido', function (): void {
    ($this->requestOtp)(['consent' => false])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    ($this->requestOtp)(['phone' => '123'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'INVALID_PHONE');
});

it('no expone el código cuando el modo depuración está apagado', function (): void {
    config(['booking.otp.debug' => false]);

    ($this->requestOtp)()
        ->assertStatus(202)
        ->assertJsonMissingPath('data.debug_code');
});
