<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use Illuminate\Broadcasting\PrivateChannel;

/**
 * Canales privados tenant-scoped del §8.7 (T-202/T-204).
 */
final class RealtimeChannels
{
    public static function admin(string $tenantId): PrivateChannel
    {
        return new PrivateChannel(sprintf('tenant.%s.admin', $tenantId));
    }

    public static function barber(string $tenantId, int $barberId): PrivateChannel
    {
        return new PrivateChannel(sprintf('tenant.%s.barber.%d', $tenantId, $barberId));
    }

    public static function queue(string $tenantId): PrivateChannel
    {
        return new PrivateChannel(sprintf('tenant.%s.queue', $tenantId));
    }

    public static function availability(string $tenantId, int $barberId): PrivateChannel
    {
        return new PrivateChannel(sprintf('tenant.%s.availability.%d', $tenantId, $barberId));
    }
}
