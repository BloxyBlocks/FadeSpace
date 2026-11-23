<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Tenancy\ProvisionTenant;
use App\Application\Tenancy\ProvisionTenantInput;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;
use Illuminate\Console\Command;

/**
 * Aprovisiona un tenant y su administrador inicial (RF-01).
 *
 * Ejemplo:
 *   php artisan tenant:create --domain=demo.fadespace.test --name="Demo"
 *     --admin-name="Ana" --admin-phone=+573001234567 --admin-password="ClaveSegura123"
 */
final class CreateTenantCommand extends Command
{
    protected $signature = 'tenant:create
        {--domain= : Dominio público del tenant}
        {--name= : Nombre comercial}
        {--plan=free_chair : free_chair, pro_barbershop o enterprise}
        {--admin-name= : Nombre del administrador}
        {--admin-phone= : Teléfono E.164 o celular colombiano de 10 dígitos}
        {--admin-email= : Correo opcional del administrador}
        {--admin-password= : Contraseña de al menos 12 caracteres}';

    protected $description = 'Crea una barbería (tenant) con su administrador y configuración por defecto.';

    public function handle(ProvisionTenant $provision): int
    {
        try {
            $planValue = $this->optionString('plan') ?? Plan::FreeChair->value;
            $plan = Plan::tryFrom($planValue);

            if ($plan === null) {
                $this->error(sprintf('Plan inválido: %s.', $planValue));

                return self::FAILURE;
            }

            $domain = TenantDomain::fromString($this->requireOption('domain', 'Dominio del tenant'));
            $phone = PhoneNumber::fromString($this->requireOption('admin-phone', 'Teléfono del administrador'));

            $result = $provision->handle(new ProvisionTenantInput(
                domain: $domain,
                businessName: $this->requireOption('name', 'Nombre del negocio'),
                plan: $plan,
                settings: TenantSettings::defaults(),
                adminName: $this->requireOption('admin-name', 'Nombre del administrador'),
                adminPhone: $phone,
                adminPassword: $this->requirePassword(),
                adminEmail: $this->optionString('admin-email'),
            ));

            $this->info(sprintf(
                'Tenant creado: %s (%s) con administrador #%d.',
                $result->tenant->businessName,
                $result->tenant->domain->value(),
                $result->admin->id,
            ));

            return self::SUCCESS;
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function requireOption(string $name, string $question): string
    {
        $value = $this->optionString($name);

        if ($value !== null) {
            return $value;
        }

        $answer = $this->ask($question);
        $value = is_string($answer) ? trim($answer) : '';

        if ($value === '') {
            throw new DomainException('MISSING_ARGUMENT', sprintf('Falta el valor de --%s.', $name));
        }

        return $value;
    }

    private function requirePassword(): string
    {
        $value = $this->optionString('admin-password');

        if ($value !== null) {
            return $value;
        }

        $answer = $this->secret('Contraseña del administrador (mínimo 12 caracteres)');
        $value = is_string($answer) ? $answer : '';

        if ($value === '') {
            throw new DomainException('MISSING_ARGUMENT', 'Falta el valor de --admin-password.');
        }

        return $value;
    }

    private function optionString(string $name): ?string
    {
        $value = $this->option($name);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
