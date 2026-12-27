<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime\Broadcasts;

use App\Application\Catalog\Events\ChairBlocked as ChairBlockedEvent;
use App\Infrastructure\Realtime\RealtimeChannels;
use App\Infrastructure\Realtime\RealtimePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Bloqueo rápido o programado de una silla: dashboard, fila y disponibilidad
 * (RF-27, §8.7, T-203).
 */
final class ChairBlocked implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public ChairBlockedEvent $event)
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
            RealtimeChannels::queue($tenantId),
            RealtimeChannels::availability($tenantId, $this->event->barberId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChairBlocked';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $block = $this->event->block;

        return RealtimePayload::envelope(
            $this->event->tenantId->value(),
            [
                'action' => $this->event->action,
                'barber_id' => $this->event->barberId,
                'block_id' => $block->id,
                'starts_at' => RealtimePayload::instant($block->startsAt),
                'ends_at' => RealtimePayload::instant($block->endsAt),
                'reason' => $block->reason->value,
            ],
        );
    }
}
