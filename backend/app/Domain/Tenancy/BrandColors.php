<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;

/**
 * Paleta de marca del tenant usada por la página de reserva (RF-06).
 */
final readonly class BrandColors
{
    public function __construct(
        public string $primary = '#0F172A',
        public string $secondary = '#F97316',
        public string $accent = '#22C55E',
    ) {
        foreach ([
            'primario' => $this->primary,
            'secundario' => $this->secondary,
            'de acento' => $this->accent,
        ] as $label => $color) {
            if (preg_match('/^#[0-9A-F]{6}$/', $color) !== 1) {
                throw self::invalid(sprintf(
                    'El color %s debe usar el formato hexadecimal #RRGGBB.',
                    $label,
                ));
            }
        }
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

        return new self(
            primary: self::color($data, 'primary_color', $defaults->primary),
            secondary: self::color($data, 'secondary_color', $defaults->secondary),
            accent: self::color($data, 'accent_color', $defaults->accent),
        );
    }

    /**
     * @return array{primary_color: string, secondary_color: string, accent_color: string}
     */
    public function toArray(): array
    {
        return [
            'primary_color' => $this->primary,
            'secondary_color' => $this->secondary,
            'accent_color' => $this->accent,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function color(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? $default;

        if (! is_string($value) || $value === '') {
            return $default;
        }

        return strtoupper($value);
    }

    private static function invalid(string $message): DomainException
    {
        return new DomainException('INVALID_TENANT_SETTINGS', $message, 422);
    }
}
