<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime\Broadcasts;

use App\Application\Billing\Events\TransactionRegistered as TransactionRegisteredEvent;
use App\Infrastructure\Realtime\RealtimeChannels;
use App\Infrastructure\Realtime\RealtimePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se registró un cobro: dashboard (caja) y barbero (métricas)
 * (RF-27, §8.7, T-203).
 */
final class TransactionRegistered implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public TransactionRegisteredEvent $event)
    {
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $tenantId = $this->event->tenantId->value();

        return [
            RealtimeChannels::admin($tenantId),
            RealtimeChannels::barber($tenantId, $this->event->barberId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'TransactionRegistered';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return RealtimePayload::envelope(
            $this->event->tenantId->value(),
            [
                'transaction_id' => $this->event->transactionId,
                'appointment_id' => $this->event->appointmentId,
                'barber_id' => $this->event->barberId,
                'amount' => $this->event->amount,
                'kind' => $this->event->kind,
                'payment_method' => $this->event->paymentMethod,
                'registered_at' => $this->event->registeredAt,
            ],
        );
    }
}
