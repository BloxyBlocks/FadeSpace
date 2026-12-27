<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Shared\DomainException;

/**
 * Duración y *buffer* de un servicio que participa en una reserva (RN-08).
 */
final readonly class ServiceDuration
{
    public function __construct(
        public int $durationMinutes,
        public int $bufferMinutes = 0,
    ) {
        if ($durationMinutes < 1) {
            throw new DomainException(
                'INVALID_SERVICE_DURATION',
                'La duración del servicio debe ser mayor que cero.',
                422,
            );
        }

        if ($bufferMinutes < 0) {
            throw new DomainException(
                'INVALID_SERVICE_DURATION',
                'El buffer del servicio no puede ser negativo.',
                422,
            );
        }
    }

    /**
     * Duración ocupada de varios servicios: suma de duraciones + el mayor
     * *buffer* aplicado una sola vez al final (RN-08).
     *
     * @param  list<self>  $services
     */
    public static function occupiedMinutes(array $services): int
    {
        if ($services === []) {
            throw new DomainException(
                'SERVICES_REQUIRED',
                'La reserva debe incluir al menos un servicio.',
                422,
            );
        }

        $total = 0;
        $buffer = 0;

        foreach ($services as $service) {
            $total += $service->durationMinutes;
            $buffer = max($buffer, $service->bufferMinutes);
        }

        return $total + $buffer;
    }

    /**
     * Mayor *buffer* entre los servicios (aplicado al final de la cita).
     *
     * @param  list<self>  $services
     */
    public static function maxBuffer(array $services): int
    {
        $buffer = 0;

        foreach ($services as $service) {
            $buffer = max($buffer, $service->bufferMinutes);
        }

        return $buffer;
    }
}
