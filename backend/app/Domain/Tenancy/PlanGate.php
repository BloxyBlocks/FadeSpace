<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Exceptions\PlanLimitReached;

/**
 * Límites por plan (RN-44, ESC-20). En E-02 solo aplica el límite de barberos
 * activos; T-330 amplía el resto de capacidades.
 */
final class PlanGate
{
    public function assertCanActivateBarber(Plan $plan, int $activeBarbers): void
    {
        $limit = $plan->maxActiveBarbers();

        if ($limit !== null && $activeBarbers >= $limit) {
            throw PlanLimitReached::forBarbers($plan, $limit);
        }
    }
}
