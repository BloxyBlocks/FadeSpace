<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Redis;

/**
 * Operaciones mínimas de Redis usadas por el almacén de holds.
 *
 * Se abstrae para poder probar el almacén sin un servidor Redis real y para
 * mantener el script Lua como única operación de escritura compuesta.
 */
interface RedisClient
{
    /**
     * @param  list<string>  $keys
     * @param  list<string|int>  $args
     */
    public function eval(string $script, array $keys, array $args): mixed;

    public function get(string $key): ?string;

    /**
     * @param  list<string>  $keys
     * @return list<string|null>
     */
    public function mget(array $keys): array;

    public function delete(string ...$keys): int;

    public function sadd(string $key, string ...$members): int;

    public function srem(string $key, string ...$members): int;

    /**
     * @return list<string>
     */
    public function smembers(string $key): array;
}
