<?php

declare(strict_types=1);

namespace App\Application\Billing\Events;

use App\Domain\Shared\TenantId;

/**
 * Evento de dominio: se registró un cobro (RF-27, T-203).
 */
final readonly class TransactionRegistered
{
    public function __construct(
        public TenantId $tenantId,
        public int $transactionId,
        public int $barberId,
        public string $amount,
        public string $kind,
        public string $paymentMethod,
        public string $registeredAt,
        public ?int $appointmentId = null,
    ) {
    }
}
