<?php

declare(strict_types=1);

use App\Domain\Shared\DomainException;
use App\Domain\Tenancy\BrandColors;
use App\Domain\Tenancy\BusinessDay;
use App\Domain\Tenancy\BusinessHours;
use App\Domain\Tenancy\TenantSettings;

it('aplica los valores por defecto de Colombia', function (): void {
    $settings = TenantSettings::defaults();

    expect($settings->timezone)->toBe('America/Bogota')
        ->and($settings->currency)->toBe('COP')
        ->and($settings->slotGridMinutes)->toBe(15)
        ->and($settings->cancelWindowMinutes)->toBe(60)
        ->and($settings->paymentMethods)->toContain('cash', 'nequi')
        ->and($settings->businessHours->days)->toHaveCount(7)
        ->and($settings->businessDay(0)->isOpen)->toBeFalse()
        ->and($settings->businessDay(1)->opensAt)->toBe('09:00')
        ->and($settings->brand->primary)->toBe('#0F172A');
});

it('reconstruye la configuración desde JSON', function (): void {
    $settings = TenantSettings::fromArray([
        'timezone' => 'America/Lima',
        'slot_grid_minutes' => 20,
        'payment_methods' => ['cash'],
        'business_hours' => BusinessHours::defaults()->toArray(),
        'brand' => ['primary_color' => '#112233'],
    ]);

    expect($settings->timezone)->toBe('America/Lima')
        ->and($settings->slotGridMinutes)->toBe(20)
        ->and($settings->paymentMethods)->toBe(['cash'])
        ->and($settings->brand->primary)->toBe('#112233')
        ->and($settings->brand->secondary)->toBe('#F97316');
});

it('rechaza una cuadrícula no permitida', function (): void {
    expect(fn () => TenantSettings::fromArray(['slot_grid_minutes' => 7]))
        ->toThrow(DomainException::class);
});

it('rechaza un horario de atención incompleto o inválido', function (): void {
    expect(fn () => new BusinessHours([
        BusinessDay::open(1, '09:00', '19:00'),
    ]))->toThrow(DomainException::class);

    expect(fn () => BusinessDay::open(1, '20:00', '08:00'))
        ->toThrow(DomainException::class);

    expect(fn () => BusinessDay::open(8, '09:00', '19:00'))
        ->toThrow(DomainException::class);
});

it('rechaza colores y métodos de pago inválidos', function (): void {
    expect(fn () => new BrandColors(primary: 'azul'))
        ->toThrow(DomainException::class);

    expect(fn () => TenantSettings::fromArray(['payment_methods' => ['bitcoin']]))
        ->toThrow(DomainException::class);

    expect(fn () => TenantSettings::fromArray(['payment_methods' => ['cash', 'cash']]))
        ->toThrow(DomainException::class);

    expect(fn () => TenantSettings::fromArray(['max_advance_days' => 0]))
        ->toThrow(DomainException::class);
});
