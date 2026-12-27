<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

/**
 * Minimiza el nombre del cliente para canales visibles en sala (RN-29).
 *
 * Devuelve solo nombre de pila e inicial del apellido (`Juan P.`); nunca
 * expone el apellido completo ni el teléfono.
 */
final class CustomerDisplayName
{
    public const FALLBACK = 'Cliente';

    public static function from(?string $name): string
    {
        $normalized = trim((string) $name);

        if ($normalized === '') {
            return self::FALLBACK;
        }

        $parts = preg_split('/\s+/u', $normalized);

        if ($parts === false) {
            return $normalized;
        }

        $words = array_values(array_filter(
            $parts,
            static fn (string $part): bool => $part !== '',
        ));

        if ($words === []) {
            return self::FALLBACK;
        }

        $first = $words[0];

        if (count($words) === 1) {
            return $first;
        }

        $surname = $words[count($words) - 1];
        $initial = mb_strtoupper(mb_substr($surname, 0, 1));

        return sprintf('%s %s.', $first, $initial);
    }
}
