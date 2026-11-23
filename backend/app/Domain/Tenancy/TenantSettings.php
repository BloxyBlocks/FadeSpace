<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;
use DateTimeZone;

/**
 * Configuración inicial del tenant (`tenants.settings`).
 *
 * En E-02 solo se modelan los valores por defecto de Colombia y las reglas de
 * agenda que necesita la provisión. T-121 amplía el esquema y sus endpoints.
 */
final readonly class TenantSettings
{
    /** @var list<int> */
    private const ALLOWED_SLOT_GRIDS = [5, 10, 15, 20, 30];

    /**
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        public string $timezone = 'America/Bogota',
        public string $currency = 'COP',
        public string $locale = 'es_CO',
        public int $slotGridMinutes = 15,
        public int $minAdvanceMinutes = 30,
        public int $maxAdvanceDays = 30,
        public int $cancelWindowMinutes = 60,
        public int $graceMinutes = 15,
        public array $paymentMethods = ['cash', 'nequi', 'daviplata', 'card', 'transfer'],
    ) {
        $this->assertValid();
    }

    public static function defaults(): self
    {
        return new self();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $defaults = self::defaults();

        $paymentMethods = $defaults->paymentMethods;

        if (isset($data['payment_methods']) && is_array($data['payment_methods'])) {
            $paymentMethods = array_values(array_filter(
                $data['payment_methods'],
                static fn (mixed $method): bool => is_string($method) && $method !== '',
            ));
        }

        return new self(
            timezone: self::string($data, 'timezone', $defaults->timezone),
            currency: self::string($data, 'currency', $defaults->currency),
            locale: self::string($data, 'locale', $defaults->locale),
            slotGridMinutes: self::integer($data, 'slot_grid_minutes', $defaults->slotGridMinutes),
            minAdvanceMinutes: self::integer($data, 'min_advance_minutes', $defaults->minAdvanceMinutes),
            maxAdvanceDays: self::integer($data, 'max_advance_days', $defaults->maxAdvanceDays),
            cancelWindowMinutes: self::integer($data, 'cancel_window_minutes', $defaults->cancelWindowMinutes),
            graceMinutes: self::integer($data, 'grace_minutes', $defaults->graceMinutes),
            paymentMethods: $paymentMethods,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'locale' => $this->locale,
            'slot_grid_minutes' => $this->slotGridMinutes,
            'min_advance_minutes' => $this->minAdvanceMinutes,
            'max_advance_days' => $this->maxAdvanceDays,
            'cancel_window_minutes' => $this->cancelWindowMinutes,
            'grace_minutes' => $this->graceMinutes,
            'payment_methods' => $this->paymentMethods,
        ];
    }

    private function assertValid(): void
    {
        if ($this->timezone === '' || ! in_array($this->timezone, DateTimeZone::listIdentifiers(), true)) {
            throw $this->invalid('La zona horaria del tenant no es válida.');
        }

        if (preg_match('/^[A-Z]{3}$/', $this->currency) !== 1) {
            throw $this->invalid('La moneda debe ser un código ISO de tres letras mayúsculas.');
        }

        if (preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $this->locale) !== 1) {
            throw $this->invalid('El idioma debe usar el formato es_CO.');
        }

        if (! in_array($this->slotGridMinutes, self::ALLOWED_SLOT_GRIDS, true)) {
            throw $this->invalid('La cuadrícula debe ser de 5, 10, 15, 20 o 30 minutos.');
        }

        foreach ([
            'min_advance_minutes' => $this->minAdvanceMinutes,
            'max_advance_days' => $this->maxAdvanceDays,
            'cancel_window_minutes' => $this->cancelWindowMinutes,
            'grace_minutes' => $this->graceMinutes,
        ] as $field => $value) {
            if ($value < 0) {
                throw $this->invalid(sprintf('El valor de %s no puede ser negativo.', $field));
            }
        }

        if ($this->paymentMethods === []) {
            throw $this->invalid('Debe habilitarse al menos un método de pago.');
        }
    }

    private function invalid(string $message): DomainException
    {
        return new DomainException('INVALID_TENANT_SETTINGS', $message, 422);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function string(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function integer(array $data, string $key, int $default): int
    {
        $value = $data[$key] ?? $default;

        return is_int($value) ? $value : $default;
    }
}
