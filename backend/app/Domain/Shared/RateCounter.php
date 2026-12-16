<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Contador atómico con ventana deslizante para límites de tasa (RN-23).
 */
interface RateCounter
{
    /**
     * Incrementa el contador y devuelve su valor. El TTL solo se aplica al
     * crear la clave; los incrementos posteriores conservan la ventana.
     */
    public function increment(string $key, int $ttlSeconds): int;
}
