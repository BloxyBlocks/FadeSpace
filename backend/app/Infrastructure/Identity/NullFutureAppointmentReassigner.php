<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use App\Application\Identity\Ports\FutureAppointmentReassigner;

/**
 * Implementación provisional hasta que exista el modelo de citas (T-130).
 * T-140/T-144 la sustituyen por la reasignación real con bloqueo transaccional.
 */
final readonly class NullFutureAppointmentReassigner implements FutureAppointmentReassigner
{
    public function reassign(int $fromBarberId, ?int $toBarberId): int
    {
        return 0;
    }
}
