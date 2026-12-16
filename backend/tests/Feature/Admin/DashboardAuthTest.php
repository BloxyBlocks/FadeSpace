<?php

declare(strict_types=1);

use App\Livewire\Auth\Login;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'panel.fadespace.test',
        'business_name' => 'Barbería Panel',
    ]);

    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Administrador Panel',
        'phone' => '+573001112233',
        'role' => 'admin',
        'is_active' => true,
    ]);
});

it('redirige al administrador no autenticado al inicio de sesión', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->get('/dashboard')
        ->assertRedirect(route('login'));
});

it('muestra el inicio de sesión en el dominio del tenant', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->withoutVite()
        ->get('/login')
        ->assertOk()
        ->assertSee('Barbería Panel')
        ->assertSee('Entrar al panel');
});

it('autentica a un administrador activo y lo envía al tablero', function (): void {
    setTenantContext($this->tenant);

    Livewire::test(Login::class)
        ->set('phone', '+573001112233')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->admin);
});

it('rechaza credenciales inválidas sin revelar si el teléfono existe', function (): void {
    setTenantContext($this->tenant);

    Livewire::test(Login::class)
        ->set('phone', '+573001112233')
        ->set('password', 'incorrecta')
        ->call('login')
        ->assertHasErrors('phone')
        ->assertNoRedirect();

    $this->assertGuest();
});

it('no permite entrar al panel con una cuenta de barbero', function (): void {
    $barber = createTenantUser($this->tenant, [
        'name' => 'Barbero Panel',
        'phone' => '+573004445566',
        'role' => 'barber',
        'is_active' => true,
    ]);

    setTenantContext($this->tenant);

    Livewire::test(Login::class)
        ->set('phone', $barber->phone)
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('phone')
        ->assertNoRedirect();

    $this->assertGuest();
});

it('bloquea las rutas del panel para un barbero autenticado', function (): void {
    $barber = createTenantUser($this->tenant, [
        'name' => 'Barbero Panel',
        'phone' => '+573004445566',
        'role' => 'barber',
        'is_active' => true,
    ]);

    $this->withTenantHost($this->tenant->domain)
        ->actingAs($barber)
        ->get('/dashboard')
        ->assertForbidden();
});

it('sirve todas las vistas del panel a un administrador', function (string $path): void {
    $this->withTenantHost($this->tenant->domain)
        ->actingAs($this->admin)
        ->withoutVite()
        ->get($path)
        ->assertOk();
})->with([
    '/dashboard',
    '/agenda',
    '/barberos',
    '/servicios',
    '/horarios',
    '/configuracion',
    '/auditoria',
]);

it('cierra la sesión y vuelve al inicio de sesión', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->actingAs($this->admin)
        ->post('/logout')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
