<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime\Broadcasts;

use App\Application\Booking\AppointmentRecord;
use App\Infrastructure\Realtime\RealtimeAppointmentPayload;
use App\Infrastructure\Realtime\RealtimeChannels;
use App\Infrastructure\Realtime\RealtimePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cita reprogramada: dashboard y barbero (RF-27, T-203).
 */
final class AppointmentRescheduled implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public AppointmentRecord $appointment)
    {
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $tenantId = $this->appointment->tenantId->value();

        return [
            RealtimeChannels::admin($tenantId),
            RealtimeChannels::barber($tenantId, $this->appointment->barberId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'AppointmentRescheduled';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return RealtimePayload::envelope(
            $this->appointment->tenantId->value(),
            [
                ...RealtimeAppointmentPayload::for($this->appointment),
                'rescheduled' => true,
            ],
        );
    }
}
