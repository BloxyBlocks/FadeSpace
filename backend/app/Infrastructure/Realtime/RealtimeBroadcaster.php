<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use Illuminate\Broadcasting\BroadcastManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Envía broadcasts de forma tolerante a fallos (RNF-15, T-208).
 *
 * Los listeners solo se ejecutan cuando el evento de dominio ya quedó
 * confirmado (afterCommit); este servicio entrega el broadcast en ese momento.
 * Si Reverb o Redis no responden, el fallo se registra y la operación de
 * negocio que originó el evento continúa; la UI recurre a sondeo cada 15 s.
 */
final readonly class RealtimeBroadcaster
{
    public function __construct(
        private BroadcastManager $broadcasts,
        private LoggerInterface $logger,
    ) {
    }

    public function send(object $event): bool
    {
        try {
            $this->broadcasts->queue($event);

            return true;
        } catch (Throwable $exception) {
            $this->logger->warning('realtime.broadcast_failed', [
                'event' => $event::class,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
