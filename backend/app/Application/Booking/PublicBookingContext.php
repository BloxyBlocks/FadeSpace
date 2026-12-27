<?php

declare(strict_types=1);

namespace App\Application\Booking;

/**
 * Datos de solo lectura que la página pública de reserva necesita para
 * renderizar el primer paso y configurar el cliente Alpine (ADR-005).
 */
final readonly class PublicBookingContext
{
    /**
     * @param  array{business_name: string, domain: string, timezone: string, currency: string, locale: string, initials: string, hold_ttl_seconds: int, today: string, max_date: string, brand: array{primary_color: string, on_primary: string, secondary_color: string, on_secondary: string, accent_color: string}, services: list<array{id: int, name: string, price: string, price_label: string, duration_minutes: int, buffer_minutes: int}>, barbers: list<array{id: int, name: string}>} $data
     */
    public function __construct(
        private array $data,
    ) {
    }

    /**
     * @return array{business_name: string, domain: string, timezone: string, currency: string, locale: string, initials: string, hold_ttl_seconds: int, today: string, max_date: string, brand: array{primary_color: string, on_primary: string, secondary_color: string, on_secondary: string, accent_color: string}, services: list<array{id: int, name: string, price: string, price_label: string, duration_minutes: int, buffer_minutes: int}>, barbers: list<array{id: int, name: string}>}
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
