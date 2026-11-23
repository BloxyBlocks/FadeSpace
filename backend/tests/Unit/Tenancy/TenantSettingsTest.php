<?php

declare(strict_types=1);

use App\Domain\Shared\DomainException;
use App\Domain\Tenancy\TenantSettings;

it('aplica los valores por defecto de Colombia', function (): void {
    $settings = TenantSettings::defaults();

    expect($settings->timezone)->toBe('America/Bogota')
        ->and($settings->currency)->toBe('COP')
        ->and($settings->slotGridMinutes)->toBe(15)
        ->and($settings->cancelWindowMinutes)->toBe(60)
        ->and($settings->paymentMethods)->toContain('cash', 'nequi');
});

it('reconstruye la configuración desde JSON', function (): void {
    $settings = TenantSettings::fromArray([
        'timezone' => 'America/Lima',
        'slot_grid_minutes' => 20,
        'payment_methods' => ['cash'],
    ]);

    expect($settings->timezone)->toBe('America/Lima')
        ->and($settings->slotGridMinutes)->toBe(20)
        ->and($settings->paymentMethods)->toBe(['cash']);
});

it('rechaza una cuadrícula no permitida', function (): void {
    expect(fn () => TenantSettings::fromArray(['slot_grid_minutes' => 7]))
        ->toThrow(DomainException::class);
});
