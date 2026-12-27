<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\SlotHold;
use App\Application\Booking\SlotHoldDraft;
use App\Domain\Shared\TimeRange;

interface SlotHoldStore
{
    /**
     * Crea el hold de forma atómica. Si la franja ya está tomada lanza
     * `SLOT_HELD`; si la sesión tenía otro hold, lo libera (RN-11).
     */
    public function create(SlotHoldDraft $draft): SlotHold;

    public function find(string $holdId): ?SlotHold;

    public function findBySession(string $sessionId): ?SlotHold;

    public function release(string $holdId, ?string $sessionId = null): bool;

    /**
     * @return list<SlotHold>
     */
    public function listForBarber(int $barberId, string $localDate): array;

    public function hasConflict(
        int $barberId,
        string $localDate,
        TimeRange $range,
        ?string $exceptHoldId = null,
    ): bool;
}
