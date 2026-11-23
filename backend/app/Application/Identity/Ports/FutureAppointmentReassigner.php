<?php

declare(strict_types=1);

namespace App\Application\Identity\Ports;

/**
 * Reasigna las citas futuras de un barbero antes de desactivarlo.
 *
 * El modelo de citas llega en E-04 (T-130/T-140); hasta entonces la
 * implementación registrada es un no-op explícito.
 */
interface FutureAppointmentReassigner
{
    /**
     * @return int Número de citas reasignadas.
     */
    public function reassign(int $fromBarberId, ?int $toBarberId): int;
}
