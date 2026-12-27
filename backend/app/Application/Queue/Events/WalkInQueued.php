<?php

declare(strict_types=1);

namespace App\Application\Queue\Events;

use App\Domain\Shared\TenantId;

/**
 * Evento de dominio: se agregó un walk-in a la fila (RF-27, T-203).
 *
 * El nombre visible ya llega minimizado (nombre + inicial) para cumplir RN-29
 * en los canales públicos de TV y página web.
 */
final readonly class WalkInQueued
{
    public function __construct(
        public TenantId $tenantId,
        public int $appointmentId,
        public int $barberId,
        public ?int $queuePosition,
        public string $customerDisplayName,
        public ?string $estimatedStart,
        public string $status = 'confirmed',
    ) {
    }
}
