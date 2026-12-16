<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private ?string $tenantHost = null;

    private ?UserContract $actingUser = null;

    private ?string $actingGuard = null;

    /**
     * Realiza una petición como si el dominio público perteneciera al tenant.
     *
     * El cliente de pruebas de Laravel reconstruye `Host` a partir de la URL,
     * por lo que no basta con enviar la cabecera `Host`: hay que fijar también
     * el host que se usa para construir las URLs relativas.
     */
    public function withTenantHost(string $domain): static
    {
        $this->tenantHost = $domain;

        config(['app.url' => 'http://'.$domain]);

        return $this;
    }

    /**
     * Inicia sesión como personal y devuelve el token Sanctum.
     */
    public function loginAsStaff(string $domain, string $phone, string $password = 'password'): string
    {
        $response = $this->withTenantHost($domain)->postJson('/api/v1/auth/login', [
            'phone' => $phone,
            'password' => $password,
            'device_name' => 'phpunit',
        ]);

        $response->assertCreated();

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('La respuesta de login no incluyó un token.');
        }

        return $token;
    }

    /**
     * @param  string  $uri
     */
    protected function prepareUrlForRequest($uri): string
    {
        if ($this->tenantHost === null) {
            return parent::prepareUrlForRequest($uri);
        }

        return 'http://'.$this->tenantHost.'/'.ltrim((string) $uri, '/');
    }

    public function actingAs(UserContract $user, $guard = null): static
    {
        return $this->be($user, $guard);
    }

    public function be(UserContract $user, mixed $guard = null): static
    {
        $this->actingUser = $user;
        $this->actingGuard = is_string($guard) ? $guard : null;

        return parent::be($user, $guard);
    }

    /**
     * Cada petición de prueba debe autenticarse de nuevo, como en producción,
     * en lugar de reutilizar el usuario cacheado por el guard anterior.
     *
     * @param  string  $method
     * @param  \Illuminate\Support\Uri|string  $uri
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     * @param  string|null  $content
     * @return \Illuminate\Testing\TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        if ($this->actingUser !== null) {
            $this->app['auth']->guard($this->actingGuard)->setUser($this->actingUser);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
