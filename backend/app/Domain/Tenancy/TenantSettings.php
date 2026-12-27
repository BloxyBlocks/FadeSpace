<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;
use DateTimeZone;

/**
 * Configuración del tenant (`tenants.settings`, RF-06).
 *
 * Incluye horario de atención, zona horaria, marca, cuadrícula de franjas,
 * antelación mínima/máxima, ventana de cancelación, tiempo de gracia y métodos
 * de pago habilitados. Los valores se validan al construir el objeto, de modo
 * que un JSON inválido nunca llega a la base de datos.
 */
final readonly class TenantSettings
{
    /** @var list<int> */
    private const ALLOWED_SLOT_GRIDS = [5, 10, 15, 20, 30];

    /** @var list<string> */
    private const ALLOWED_PAYMENT_METHODS = ['cash', 'nequi', 'daviplata', 'card', 'transfer'];

    public BusinessHours $businessHours;

    public BrandColors $brand;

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
        ?BusinessHours $businessHours = null,
        ?BrandColors $brand = null,
    ) {
        $this->businessHours = $businessHours ?? BusinessHours::defaults();
        $this->brand = $brand ?? BrandColors::defaults();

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

        $businessHours = $defaults->businessHours;

        if (isset($data['business_hours']) && is_array($data['business_hours'])) {
            $businessHours = BusinessHours::fromArray($data['business_hours']);
        }

        $brand = $defaults->brand;

        if (isset($data['brand']) && is_array($data['brand'])) {
            $brand = BrandColors::fromArray($data['brand']);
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
            businessHours: $businessHours,
            brand: $brand,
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
            'business_hours' => $this->businessHours->toArray(),
            'brand' => $this->brand->toArray(),
        ];
    }

    public function businessDay(int $weekday): BusinessDay
    {
        return $this->businessHours->forWeekday($weekday);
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

        if ($this->maxAdvanceDays < 1 || $this->maxAdvanceDays > 365) {
            throw $this->invalid('La antelación máxima debe estar entre 1 y 365 días.');
        }

        if ($this->minAdvanceMinutes > 10_080) {
            throw $this->invalid('La antelación mínima no puede superar siete días.');
        }

        if ($this->cancelWindowMinutes > 10_080) {
            throw $this->invalid('La ventana de cancelación no puede superar siete días.');
        }

        if ($this->graceMinutes > 240) {
            throw $this->invalid('El tiempo de gracia no puede superar cuatro horas.');
        }

        if ($this->paymentMethods === []) {
            throw $this->invalid('Debe habilitarse al menos un método de pago.');
        }

        foreach ($this->paymentMethods as $method) {
            if (! in_array($method, self::ALLOWED_PAYMENT_METHODS, true)) {
                throw $this->invalid(sprintf('El método de pago %s no está permitido.', $method));
            }
        }

        if (count($this->paymentMethods) !== count(array_unique($this->paymentMethods))) {
            throw $this->invalid('Los métodos de pago no pueden repetirse.');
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

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return $default;
    }
}
