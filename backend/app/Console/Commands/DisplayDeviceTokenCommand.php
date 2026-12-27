<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Realtime\DisplayDeviceTokens;
use Illuminate\Console\Command;

/**
 * Emite un display token de solo lectura para una TV/kiosco (RN-29, T-204).
 *
 * La gestión completa de dispositivos (listar, revocar, auditar) se añade en
 * T-243/T-244; este comando permite aprovisionar el token una única vez.
 */
final class DisplayDeviceTokenCommand extends Command
{
    protected $signature = 'realtime:display-token
        {tenant : UUID del tenant o su dominio}
        {--name=TV : Nombre visible del dispositivo}';

    protected $description = 'Emite un display token de solo lectura para una pantalla de TV.';

    public function handle(DisplayDeviceTokens $tokens): int
    {
        $selector = trim((string) $this->argument('tenant'));
        $name = (string) $this->option('name');

        $tenant = Tenant::query()
            ->where('id', $selector)
            ->orWhere('domain', $selector)
            ->first();

        if (! $tenant instanceof Tenant) {
            $this->error('No existe un tenant con ese identificador o dominio.');

            return self::FAILURE;
        }

        $plain = $tokens->issue(TenantId::fromString((string) $tenant->id), $name);

        $this->line((string) json_encode([
            'tenant_id' => (string) $tenant->id,
            'name' => $name,
            'token' => $plain,
        ], JSON_THROW_ON_ERROR));

        $this->warn('Guarda el token ahora: no se vuelve a mostrar en claro.');

        return self::SUCCESS;
    }
}
