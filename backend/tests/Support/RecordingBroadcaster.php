<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Broadcasting\Broadcaster;
use RuntimeException;

/**
 * Broadcaster de pruebas que registra los eventos entregados a Reverb.
 *
 * Simula la caída del servidor WebSocket/Redis con `$fail = true` para
 * comprobar el comportamiento degradado sin perder la operación de negocio
 * (RNF-15, T-208).
 */
final class RecordingBroadcaster implements Broadcaster
{
    /**
     * @var list<array{event: string, channels: list<string>, payload: array<string, mixed>}>
     */
    public array $recorded = [];

    public bool $fail = false;

    /**
     * @param  array<int, mixed>  $channels
     * @param  array<string, mixed>  $payload
     */
    public function broadcast(array $channels, mixed $event, array $payload = []): void
    {
        if ($this->fail) {
            throw new RuntimeException('Reverb/Redis no disponible (simulado).');
        }

        $channels = array_values(array_map(
            static fn (mixed $channel): string => (string) $channel,
            $channels,
        ));

        $this->recorded[] = [
            'event' => (string) $event,
            'channels' => $channels,
            'payload' => $payload,
        ];
    }

    public function auth(mixed $request): mixed
    {
        return null;
    }

    public function validAuthenticationResponse(mixed $request, mixed $result): mixed
    {
        return null;
    }
}
