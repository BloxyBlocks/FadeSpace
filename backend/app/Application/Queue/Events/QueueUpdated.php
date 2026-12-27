<?php

declare(strict_types=1);

namespace App\Application\Queue\Events;

use App\Domain\Shared\TenantId;

/**
 * Evento de dominio: cambiaron los turnos o tiempos estimados de la fila
 * (RF-27, T-203).
 */
final readonly class QueueUpdated
{
    /**
     * @param  list<array{position: int|null, appointment_id: int, barber_id: int, customer_display_name: string, status: string, estimated_start: string|null}>  $entries
     */
    public function __construct(
        public TenantId $tenantId,
        public string $date,
        public array $entries,
        public ?int $barberId = null,
    ) {
    }
}
