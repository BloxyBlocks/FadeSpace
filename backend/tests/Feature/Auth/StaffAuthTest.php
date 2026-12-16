<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->tenant = createTenant(['domain' => 'auth.fadespace.test']);
    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Admin Auth',
        'phone' => '+573000000001',
        'email' => 'admin@auth.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->login = function (string $password = 'password'): Illuminate\Testing\TestResponse {
        return $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => $password,
            'device_name' => 'phpunit',
        ]);
    };

    $this->token = function (): string {
        $response = ($this->login)();
        $response->assertCreated();

        return (string) $response->json('access_token');
    };
});

it('inicia sesión con teléfono y contraseña y emite un token de personal', function (): void {
    $response = ($this->login)();

    $response->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('staff.id', $this->admin->id)
        ->assertJsonPath('staff.role', 'admin')
        ->assertJsonPath('staff.phone', '+573000000001')
        ->assertJsonPath('tenant.domain', 'auth.fadespace.test')
        ->assertJsonStructure(['access_token', 'expires_at', 'staff', 'tenant']);

    expect($response->json('access_token'))->toBeString()->not->toBeEmpty();

    $lastLoginAt = DB::table('users')->where('id', $this->admin->id)->value('last_login_at');

    expect($lastLoginAt)->not->toBeNull()
        ->and(Carbon::parse((string) $lastLoginAt)->diffInSeconds(now()))->toBeLessThan(60);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'auth.login',
        'user_id' => $this->admin->id,
    ]);
});

it('rechaza credenciales incorrectas sin revelar si el usuario existe', function (): void {
    ($this->login)('incorrecta')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS')
        ->assertJsonPath('message', 'El teléfono o la contraseña no son correctos.');
});

it('rechaza a un usuario desactivado', function (): void {
    createTenantUser($this->tenant, [
        'phone' => '+573000000002',
        'is_active' => false,
    ]);

    $this->withTenantHost($this->tenant->domain)
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000002',
            'password' => 'password',
        ])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('no permite usar credenciales de otro tenant', function (): void {
    createTenant(['domain' => 'otro.fadespace.test']);

    $this->withTenantHost('otro.fadespace.test')
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'password',
        ])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('expone el perfil autenticado en /auth/me', function (): void {
    $token = ($this->token)();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('staff.id', $this->admin->id)
        ->assertJsonPath('tenant.id', $this->tenant->id);
});

it('revoca el token actual al cerrar sesión', function (): void {
    $token = ($this->token)();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'auth.logout',
    ]);
});

it('lista y revoca dispositivos del usuario', function (): void {
    $token = ($this->token)();

    $devices = $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/auth/devices')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'phpunit');

    $deviceId = (int) $devices->json('data.0.id');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->deleteJson('/api/v1/auth/devices/'.$deviceId)
        ->assertNoContent();

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'auth.device_revoked')->exists())->toBeTrue();
});

it('rechaza un token de otro tenant con 403 TENANT_MISMATCH', function (): void {
    $otro = createTenant(['domain' => 'otro.fadespace.test']);
    $token = ($this->token)();

    $this->withTenantHost($otro->domain)
        ->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_MISMATCH');
});

it('limita los intentos de inicio de sesión por minuto', function (): void {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        ($this->login)('incorrecta')->assertUnauthorized();
    }

    ($this->login)('incorrecta')
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
