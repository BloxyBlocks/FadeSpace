<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Shared\Clock;
use DateTimeImmutable;
use Illuminate\Support\Carbon;

/**
 * Reloj controlable para pruebas deterministas de la reserva.
 *
 * Mantiene sincronizado el reloj de la aplicación con `Carbon::setTestNow`,
 * de modo que Eloquent, Sanctum y los casos de uso observan la misma hora.
 */
final class MutableClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(DateTimeImmutable $now)
    {
        $this->now = $now;
        $this->syncCarbon();
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now;
        $this->syncCarbon();
    }

    public function advance(string $modifier): void
    {
        $this->set($this->now->modify($modifier));
    }

    private function syncCarbon(): void
    {
        Carbon::setTestNow(Carbon::instance($this->now));
    }
}
