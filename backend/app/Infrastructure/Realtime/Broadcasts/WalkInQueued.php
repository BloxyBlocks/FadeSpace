<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime\Broadcasts;

use App\Application\Queue\Events\WalkInQueued as WalkInQueuedEvent;
use App\Infrastructure\Realtime\CustomerDisplayName;
use App\Infrastructure\Realtime\RealtimeChannels;
use App\Infrastructure\Realtime\RealtimePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se agregó un walk-in: dashboard, barbero, fila y disponibilidad
 * (RF-27, §8.7, T-203).
 */
final class WalkInQueued implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public WalkInQueuedEvent $event)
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
            RealtimeChannels::queue($tenantId),
            RealtimeChannels::availability($tenantId, $this->event->barberId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'WalkInQueued';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return RealtimePayload::envelope(
            $this->event->tenantId->value(),
            [
                'appointment_id' => $this->event->appointmentId,
                'barber_id' => $this->event->barberId,
                'queue_position' => $this->event->queuePosition,
                'customer_display_name' => CustomerDisplayName::from($this->event->customerDisplayName),
                'estimated_start' => $this->event->estimatedStart,
                'status' => $this->event->status,
            ],
        );
    }
}
