<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\OtpCode;
use App\Application\Booking\Ports\OtpStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\PhoneNumber;
use App\Infrastructure\Tenancy\TenantCache;
use DateTimeImmutable;

/**
 * OTP en Redis a través de la caché del tenant (RN-22).
 *
 * La clave efectiva es `t:{tenantId}:otp:{phone}`; el valor guarda el hash y
 * el número de intentos, nunca el código en claro.
 */
final readonly class RedisOtpStore implements OtpStore
{
    public function __construct(
        private TenantCache $cache,
        private Clock $clock,
    ) {
    }

    public function get(PhoneNumber $phone): ?OtpCode
    {
        $value = $this->cache->get($this->key($phone));

        if (! is_array($value) || ! isset($value['hash'], $value['expires_at'])) {
            return null;
        }

        return new OtpCode(
            hash: (string) $value['hash'],
            attempts: (int) ($value['attempts'] ?? 0),
            expiresAt: new DateTimeImmutable((string) $value['expires_at']),
        );
    }

    public function put(PhoneNumber $phone, string $hash, int $ttlSeconds): void
    {
        $this->cache->put($this->key($phone), [
            'hash' => $hash,
            'attempts' => 0,
            'expires_at' => $this->clock->now()
                ->modify(sprintf('+%d seconds', $ttlSeconds))
                ->format(DATE_ATOM),
        ], $ttlSeconds);
    }

    public function incrementAttempts(PhoneNumber $phone): int
    {
        $code = $this->get($phone);
        $attempts = ($code->attempts ?? 0) + 1;
        $remaining = max(
            1,
            $code === null ? 1 : $code->expiresAt->getTimestamp() - $this->clock->now()->getTimestamp(),
        );

        $this->cache->put($this->key($phone), [
            'hash' => $code->hash ?? '',
            'attempts' => $attempts,
            'expires_at' => ($code->expiresAt ?? new DateTimeImmutable('+1 second'))->format(DATE_ATOM),
        ], $remaining);

        return $attempts;
    }

    public function delete(PhoneNumber $phone): void
    {
        $this->cache->forget($this->key($phone));
    }

    private function key(PhoneNumber $phone): string
    {
        return 'otp:'.$phone->value();
    }
}
