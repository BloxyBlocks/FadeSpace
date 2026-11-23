<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private ?string $tenantHost = null;

    /**
     * Realiza peticiones como si el dominio público perteneciera al tenant.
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
     * @param  string  $uri
     */
    protected function prepareUrlForRequest($uri): string
    {
        if ($this->tenantHost === null) {
            return parent::prepareUrlForRequest($uri);
        }

        return 'http://'.$this->tenantHost.'/'.ltrim((string) $uri, '/');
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

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
