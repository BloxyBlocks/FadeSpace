<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\Clock;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotResolved;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Acceso al tenant y a la hora local desde los componentes del dashboard.
 *
 * El tenant siempre llega resuelto por dominio (`ResolveTenant`) y nunca desde
 * el cuerpo de la petición (C-03).
 */
trait InteractsWithDashboard
{
    protected function tenantId(): TenantId
    {
        return app(TenantContext::class)->requireId();
    }

    protected function tenant(): TenantRecord
    {
        $tenant = app(TenantContext::class)->tenant();

        if ($tenant === null) {
            throw new TenantNotResolved();
        }

        return $tenant;
    }

    protected function timezone(): DateTimeZone
    {
        return new DateTimeZone($this->tenant()->settings->timezone);
    }

    protected function localToday(): string
    {
        return app(Clock::class)->now()->setTimezone($this->timezone())->format('Y-m-d');
    }

    protected function localTime(DateTimeImmutable $utc): DateTimeImmutable
    {
        return $utc->setTimezone($this->timezone());
    }
}
