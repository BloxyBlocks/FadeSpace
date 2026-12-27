<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Sobre común de los eventos y snapshots de tiempo real (RF-27, §8.7).
 *
 * Todo mensaje incluye `version`, `emitted_at` (UTC con milisegundos) y
 * `tenant_id`, de modo que el cliente pueda medir latencia y ordenar eventos.
 */
final class RealtimePayload
{
    public const VERSION = 1;

    public const TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    /**
     * Instante UTC con milisegundos para `emitted_at` o marcas de tiempo.
     */
    public static function instant(?DateTimeInterface $value = null): string
    {
        $instant = $value === null
            ? now('UTC')
            : DateTimeImmutable::createFromInterface($value);

        return $instant
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(self::TIMESTAMP_FORMAT);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{version: int, emitted_at: string, tenant_id: string, data: array<string, mixed>}
     */
    public static function envelope(string $tenantId, array $data, ?DateTimeInterface $emittedAt = null): array
    {
        return [
            'version' => self::VERSION,
            'emitted_at' => self::instant($emittedAt),
            'tenant_id' => $tenantId,
            'data' => $data,
        ];
    }
}
