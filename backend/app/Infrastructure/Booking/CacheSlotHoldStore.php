<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Booking\SlotHold;
use App\Application\Booking\SlotHoldDraft;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TimeRange;
use App\Infrastructure\Tenancy\TenantCache;
use DateTimeImmutable;

/**
 * Implementación de holds sobre la caché atómica disponible.
 *
 * En producción se usa `RedisSlotHoldStore`; esta variante permite operar con
 * el almacén `array`/`database` y cubre la degradación sin Redis (RNF-15).
 */
final readonly class CacheSlotHoldStore implements SlotHoldStore
{
    public function __construct(
        private TenantCache $cache,
        private Clock $clock,
    ) {
    }

    public function create(SlotHoldDraft $draft): SlotHold
    {
        $previous = $this->findBySession($draft->sessionId);

        if ($previous !== null) {
            $this->release($previous->id, $draft->sessionId);
        }

        $id = bin2hex(random_bytes(16));
        $slotKey = $this->slotKey($draft->barberId, $draft->localDate, $draft->start->getTimestamp());

        $cacheSlotKey = $this->cache->key($slotKey);

        if (! $this->cache->store()->add($cacheSlotKey, $id, $draft->ttlSeconds)) {
            // La entrada puede seguir en caché con un TTL real mayor que el
            // reloj lógico de la aplicación; si el hold ya venció, se libera.
            $existingId = $this->cache->get($slotKey);

            if (is_string($existingId) && $this->find($existingId) === null) {
                // `release()` no puede reconstruir un hold vencido, así que
                // limpiamos directamente la clave de franja y su índice.
                $this->cache->store()->forget($cacheSlotKey);
                $this->cache->forget($this->holdKey($existingId));
                $this->removeFromIndex($draft->barberId, $draft->localDate, $existingId, $draft->ttlSeconds);
            }

            if (! $this->cache->store()->add($cacheSlotKey, $id, $draft->ttlSeconds)) {
                throw new DomainException(
                    'SLOT_HELD',
                    'Otra persona está reservando esta franja. Elige otra o espera unos segundos.',
                    409,
                );
            }
        }

        $expiresAt = $this->clock->now()->modify(sprintf('+%d seconds', $draft->ttlSeconds));

        $hold = new SlotHold(
            id: $id,
            sessionId: $draft->sessionId,
            barberId: $draft->barberId,
            localDate: $draft->localDate,
            range: new TimeRange($draft->start, $draft->end),
            expiresAt: $expiresAt,
        );

        $payload = $this->payload($hold);
        $this->cache->put($this->holdKey($id), $payload, $draft->ttlSeconds);
        $this->cache->put($this->sessionKey($draft->sessionId), $id, $draft->ttlSeconds);

        $indexKey = $this->indexKey($draft->barberId, $draft->localDate);
        $index = $this->cache->get($indexKey);
        $index = is_array($index) ? $index : [];
        $index[] = $id;
        $this->cache->put($indexKey, array_values(array_unique($index)), $draft->ttlSeconds + 60);

        return $hold;
    }

    public function find(string $holdId): ?SlotHold
    {
        $payload = $this->cache->get($this->holdKey($holdId));

        return $this->fromPayload($payload);
    }

    public function findBySession(string $sessionId): ?SlotHold
    {
        $holdId = $this->cache->get($this->sessionKey($sessionId));

        return is_string($holdId) ? $this->find($holdId) : null;
    }

    public function release(string $holdId, ?string $sessionId = null): bool
    {
        $hold = $this->find($holdId);

        if ($hold === null) {
            return false;
        }

        if ($sessionId !== null && $hold->sessionId !== $sessionId) {
            return false;
        }

        $this->cache->forget($this->holdKey($hold->id));
        $this->cache->forget($this->slotKey(
            $hold->barberId,
            $hold->localDate,
            $hold->range->start->getTimestamp(),
        ));

        $currentSession = $this->cache->get($this->sessionKey($hold->sessionId));

        if ($currentSession === $hold->id) {
            $this->cache->forget($this->sessionKey($hold->sessionId));
        }

        $indexKey = $this->indexKey($hold->barberId, $hold->localDate);
        $index = $this->cache->get($indexKey);
        $index = is_array($index) ? $index : [];
        $this->cache->put(
            $indexKey,
            array_values(array_filter($index, static fn (mixed $id): bool => $id !== $hold->id)),
            300,
        );

        return true;
    }

    public function listForBarber(int $barberId, string $localDate): array
    {
        $index = $this->cache->get($this->indexKey($barberId, $localDate));
        $index = is_array($index) ? $index : [];
        $holds = [];

        foreach ($index as $holdId) {
            if (! is_string($holdId)) {
                continue;
            }

            $hold = $this->find($holdId);

            if ($hold !== null) {
                $holds[] = $hold;
            }
        }

        return $holds;
    }

    public function hasConflict(
        int $barberId,
        string $localDate,
        TimeRange $range,
        ?string $exceptHoldId = null,
    ): bool {
        foreach ($this->listForBarber($barberId, $localDate) as $hold) {
            if ($hold->id === $exceptHoldId) {
                continue;
            }

            if ($hold->range->overlaps($range)) {
                return true;
            }
        }

        return false;
    }

    private function removeFromIndex(int $barberId, string $localDate, string $holdId, int $ttlSeconds): void
    {
        $indexKey = $this->indexKey($barberId, $localDate);
        $index = $this->cache->get($indexKey);
        $index = is_array($index) ? $index : [];
        $this->cache->put(
            $indexKey,
            array_values(array_filter($index, static fn (mixed $id): bool => $id !== $holdId)),
            $ttlSeconds + 60,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SlotHold $hold): array
    {
        return [
            'id' => $hold->id,
            'session_id' => $hold->sessionId,
            'barber_id' => $hold->barberId,
            'date' => $hold->localDate,
            'start' => $hold->range->start->format(DATE_ATOM),
            'end' => $hold->range->end->format(DATE_ATOM),
            'expires_at' => $hold->expiresAt->format(DATE_ATOM),
        ];
    }

    private function fromPayload(mixed $payload): ?SlotHold
    {
        if (! is_array($payload)) {
            return null;
        }

        $expiresAt = isset($payload['expires_at'])
            ? new DateTimeImmutable((string) $payload['expires_at'])
            : null;

        if ($expiresAt === null || $expiresAt <= $this->clock->now()) {
            return null;
        }

        return new SlotHold(
            id: (string) $payload['id'],
            sessionId: (string) $payload['session_id'],
            barberId: (int) $payload['barber_id'],
            localDate: (string) $payload['date'],
            range: new TimeRange(
                new DateTimeImmutable((string) $payload['start']),
                new DateTimeImmutable((string) $payload['end']),
            ),
            expiresAt: $expiresAt,
        );
    }

    private function holdKey(string $id): string
    {
        return 'hold:'.$id;
    }

    private function sessionKey(string $sessionId): string
    {
        return 'hold:session:'.$sessionId;
    }

    private function slotKey(int $barberId, string $date, int $startTimestamp): string
    {
        return sprintf('hold:slot:%d:%s:%d', $barberId, $date, $startTimestamp);
    }

    private function indexKey(int $barberId, string $date): string
    {
        return sprintf('holds:%d:%s', $barberId, $date);
    }
}
