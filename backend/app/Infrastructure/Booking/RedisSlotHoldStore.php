<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Booking\SlotHold;
use App\Application\Booking\SlotHoldDraft;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TimeRange;
use App\Infrastructure\Booking\Redis\RedisClient;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use JsonException;

/**
 * Hold atómico en Redis (ADR-003, RN-11).
 *
 * El script Lua comprueba y escribe la franja en una sola operación: nunca se
 * usa `SETNX` seguido de otro comando.
 */
final readonly class RedisSlotHoldStore implements SlotHoldStore
{
    private const CREATE_SCRIPT = <<<'LUA'
local slotKey = KEYS[1]
local sessionKey = KEYS[2]
local holdKey = KEYS[3]
local indexKey = KEYS[4]

local holdId = ARGV[1]
local payload = ARGV[2]
local ttl = tonumber(ARGV[3])
local previousHoldId = ARGV[4]
local previousSlotKey = ARGV[5]
local previousHoldKey = ARGV[6]

if redis.call('EXISTS', slotKey) == 1 then
    return 0
end

if previousHoldId ~= '' then
    if previousSlotKey ~= '' then
        redis.call('DEL', previousSlotKey)
    end
    if previousHoldKey ~= '' then
        redis.call('DEL', previousHoldKey)
    end
    redis.call('SREM', indexKey, previousHoldId)
end

redis.call('SET', slotKey, holdId, 'EX', ttl)
redis.call('SET', sessionKey, holdId, 'EX', ttl)
redis.call('SET', holdKey, payload, 'EX', ttl)
redis.call('SADD', indexKey, holdId)
redis.call('EXPIRE', indexKey, ttl + 60)

return 1
LUA;

    public function __construct(
        private RedisClient $redis,
        private TenantContext $context,
        private Clock $clock,
    ) {
    }

    public function create(SlotHoldDraft $draft): SlotHold
    {
        $previous = $this->findBySession($draft->sessionId);
        $id = bin2hex(random_bytes(16));
        $expiresAt = $this->clock->now()->modify(sprintf('+%d seconds', $draft->ttlSeconds));
        $hold = new SlotHold(
            id: $id,
            sessionId: $draft->sessionId,
            barberId: $draft->barberId,
            localDate: $draft->localDate,
            range: new TimeRange($draft->start, $draft->end),
            expiresAt: $expiresAt,
        );

        if ($previous !== null) {
            $this->redis->srem($this->indexKey($previous->barberId, $previous->localDate), $previous->id);
        }

        $result = $this->redis->eval(
            self::CREATE_SCRIPT,
            [
                $this->slotKey($draft->barberId, $draft->localDate, $draft->start->getTimestamp()),
                $this->sessionKey($draft->sessionId),
                $this->holdKey($id),
                $this->indexKey($draft->barberId, $draft->localDate),
            ],
            [
                $id,
                $this->encode($this->payload($hold)),
                $draft->ttlSeconds,
                $previous->id ?? '',
                $previous === null ? '' : $this->slotKey(
                    $previous->barberId,
                    $previous->localDate,
                    $previous->range->start->getTimestamp(),
                ),
                $previous === null ? '' : $this->holdKey($previous->id),
            ],
        );

        if ((int) $result !== 1) {
            throw new DomainException(
                'SLOT_HELD',
                'Otra persona está reservando esta franja. Elige otra o espera unos segundos.',
                409,
            );
        }

        return $hold;
    }

    public function find(string $holdId): ?SlotHold
    {
        $payload = $this->redis->get($this->holdKey($holdId));

        return $payload === null ? null : $this->decode($payload);
    }

    public function findBySession(string $sessionId): ?SlotHold
    {
        $holdId = $this->redis->get($this->sessionKey($sessionId));

        return $holdId === null ? null : $this->find($holdId);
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

        $this->redis->delete(
            $this->holdKey($hold->id),
            $this->slotKey(
                $hold->barberId,
                $hold->localDate,
                $hold->range->start->getTimestamp(),
            ),
        );

        $currentSession = $this->redis->get($this->sessionKey($hold->sessionId));

        if ($currentSession === $hold->id) {
            $this->redis->delete($this->sessionKey($hold->sessionId));
        }

        $this->redis->srem($this->indexKey($hold->barberId, $hold->localDate), $hold->id);

        return true;
    }

    public function listForBarber(int $barberId, string $localDate): array
    {
        $indexKey = $this->indexKey($barberId, $localDate);
        $ids = $this->redis->smembers($indexKey);

        if ($ids === []) {
            return [];
        }

        $payloads = $this->redis->mget(array_map(fn (string $id): string => $this->holdKey($id), $ids));
        $holds = [];
        $stale = [];

        foreach ($ids as $position => $id) {
            $payload = $payloads[$position] ?? null;
            $hold = $payload === null ? null : $this->decode($payload);

            if ($hold === null || $hold->expiresAt <= $this->clock->now()) {
                $stale[] = $id;
                continue;
            }

            $holds[] = $hold;
        }

        if ($stale !== []) {
            $this->redis->srem($indexKey, ...$stale);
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

    private function prefix(): string
    {
        return 't:'.$this->context->requireId()->value().':';
    }

    private function holdKey(string $id): string
    {
        return $this->prefix().'hold:'.$id;
    }

    private function sessionKey(string $sessionId): string
    {
        return $this->prefix().'hold:session:'.$sessionId;
    }

    private function slotKey(int $barberId, string $date, int $startTimestamp): string
    {
        return $this->prefix().sprintf('hold:slot:%d:%s:%d', $barberId, $date, $startTimestamp);
    }

    private function indexKey(int $barberId, string $date): string
    {
        return $this->prefix().sprintf('holds:%d:%s', $barberId, $date);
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

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        try {
            return json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('HOLD_ENCODING_FAILED', 'No se pudo crear el hold.', 500);
        }
    }

    private function decode(string $payload): ?SlotHold
    {
        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data)
            || ! isset($data['id'], $data['session_id'], $data['barber_id'], $data['date'], $data['start'], $data['end'], $data['expires_at'])) {
            return null;
        }

        $expiresAt = new DateTimeImmutable((string) $data['expires_at']);

        if ($expiresAt <= $this->clock->now()) {
            return null;
        }

        return new SlotHold(
            id: (string) $data['id'],
            sessionId: (string) $data['session_id'],
            barberId: (int) $data['barber_id'],
            localDate: (string) $data['date'],
            range: new TimeRange(
                new DateTimeImmutable((string) $data['start']),
                new DateTimeImmutable((string) $data['end']),
            ),
            expiresAt: $expiresAt,
        );
    }
}
