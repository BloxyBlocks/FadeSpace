<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Catalog\ServiceRecord;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use DateTimeZone;

/**
 * Arma el contexto público de reserva por tenant (RF-06, RF-08, ADR-005).
 *
 * No ejecuta reglas de negocio: expone catálogo activo, marca y parámetros
 * operativos para que Blade/Alpine deleguen las decisiones a la API pública.
 */
final readonly class GetPublicBookingContext
{
    public function __construct(
        private TenantStore $tenants,
        private ServiceStore $services,
        private StaffStore $staff,
        private BookingPolicy $policy,
        private Clock $clock,
    ) {
    }

    public function handle(TenantId $tenantId): PublicBookingContext
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $settings = $tenant->settings;
        $timezone = new DateTimeZone($settings->timezone);
        $now = $this->clock->now()->setTimezone($timezone);
        $today = $now->format('Y-m-d');
        $maxDate = $now->modify(sprintf('+%d days', $settings->maxAdvanceDays))->format('Y-m-d');
        $brand = $settings->brand;

        $services = array_map(
            fn (ServiceRecord $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'price' => $service->price,
                'price_label' => self::money($service->price, $settings->currency),
                'duration_minutes' => $service->durationMinutes,
                'buffer_minutes' => $service->bufferMinutes,
            ],
            $this->services->list(false),
        );

        $barbers = array_map(
            static fn (StaffRecord $barber): array => [
                'id' => $barber->id,
                'name' => $barber->name,
            ],
            $this->staff->listBarbers(false),
        );

        return new PublicBookingContext([
            'business_name' => $tenant->businessName,
            'domain' => $tenant->domain->value(),
            'timezone' => $settings->timezone,
            'currency' => $settings->currency,
            'locale' => $settings->locale,
            'initials' => self::initials($tenant->businessName),
            'hold_ttl_seconds' => $this->policy->holdTtlSeconds,
            'today' => $today,
            'max_date' => $maxDate,
            'brand' => [
                'primary_color' => $brand->primary,
                'on_primary' => self::onColor($brand->primary),
                'secondary_color' => $brand->secondary,
                'on_secondary' => self::onColor($brand->secondary),
                'accent_color' => $brand->accent,
            ],
            'services' => array_values($services),
            'barbers' => array_values($barbers),
        ]);
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            if ($word !== '') {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        return $initials !== '' ? $initials : 'FS';
    }

    private static function money(string $amount, string $currency): string
    {
        $decimals = $currency === 'COP' ? 0 : 2;

        return '$ '.number_format((float) $amount, $decimals, ',', '.');
    }

    /**
     * Elige texto blanco o negro según la luminancia para mantener contraste
     * AA sobre el color de marca configurado por el tenant.
     */
    private static function onColor(string $hex): string
    {
        $channels = [
            hexdec(substr($hex, 1, 2)) / 255,
            hexdec(substr($hex, 3, 2)) / 255,
            hexdec(substr($hex, 5, 2)) / 255,
        ];

        $linear = array_map(
            static fn (float $channel): float => $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];

        return $luminance > 0.179 ? '#000000' : '#FFFFFF';
    }
}
