<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use App\Domain\Shared\DomainException;
use App\Domain\Tenancy\Plan;

final class PlanLimitReached extends DomainException
{
    public static function forBarbers(Plan $plan, int $limit): self
    {
        return new self(
            'PLAN_LIMIT_REACHED',
            sprintf(
                'El plan "%s" permite %d barbero(s) activo(s). Actualiza a "pro_barbershop" para agregar más.',
                $plan->label(),
                $limit,
            ),
            409,
        );
    }
}
