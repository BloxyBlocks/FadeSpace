<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime\Broadcasts;

use App\Application\Queue\Events\QueueUpdated as QueueUpdatedEvent;
use App\Infrastructure\Realtime\CustomerDisplayName;
use App\Infrastructure\Realtime\RealtimeChannels;
use App\Infrastructure\Realtime\RealtimePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cambiaron los turnos o tiempos estimados de la fila: TV, página web y
 * barbero (RF-27, §8.7, T-203).
 */
final class QueueUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public QueueUpdatedEvent $event)
    {
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $tenantId = $this->event->tenantId->value();
        $channels = [RealtimeChannels::queue($tenantId)];

        if ($this->event->barberId !== null) {
            $channels[] = RealtimeChannels::barber($tenantId, $this->event->barberId);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'QueueUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return RealtimePayload::envelope(
            $this->event->tenantId->value(),
            [
                'date' => $this->event->date,
                'barber_id' => $this->event->barberId,
                'entries' => array_map(
                    static fn (array $entry): array => [
                        'position' => $entry['position'],
                        'appointment_id' => $entry['appointment_id'],
                        'barber_id' => $entry['barber_id'],
                        'customer_display_name' => CustomerDisplayName::from($entry['customer_display_name']),
                        'status' => $entry['status'],
                        'estimated_start' => $entry['estimated_start'],
                    ],
                    $this->event->entries,
                ),
            ],
        );
    }
}
