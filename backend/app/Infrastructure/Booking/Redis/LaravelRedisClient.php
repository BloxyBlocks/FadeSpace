<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Redis;

use Illuminate\Contracts\Redis\Factory;

final readonly class LaravelRedisClient implements RedisClient
{
    public function __construct(
        private Factory $redis,
        private ?string $connection = null,
    ) {
    }

    public function eval(string $script, array $keys, array $args): mixed
    {
        return $this->command('eval', array_merge([$script, count($keys)], $keys, $args));
    }

    public function get(string $key): ?string
    {
        $value = $this->command('get', [$key]);

        return is_string($value) ? $value : null;
    }

    public function mget(array $keys): array
    {
        $values = $this->command('mget', [$keys]);

        return is_array($values) ? array_values(array_map(
            static fn (mixed $value): ?string => is_string($value) ? $value : null,
            $values,
        )) : [];
    }

    public function delete(string ...$keys): int
    {
        $deleted = $this->command('del', array_values($keys));

        return is_int($deleted) ? $deleted : 0;
    }

    public function sadd(string $key, string ...$members): int
    {
        $added = $this->command('sadd', array_merge([$key], array_values($members)));

        return is_int($added) ? $added : 0;
    }

    public function srem(string $key, string ...$members): int
    {
        $removed = $this->command('srem', array_merge([$key], array_values($members)));

        return is_int($removed) ? $removed : 0;
    }

    public function smembers(string $key): array
    {
        $members = $this->command('smembers', [$key]);

        return is_array($members) ? array_values(array_filter(
            $members,
            static fn (mixed $member): bool => is_string($member),
        )) : [];
    }

    /**
     * @param  list<mixed>  $parameters
     */
    private function command(string $method, array $parameters): mixed
    {
        return $this->redis->connection($this->connection)->command($method, $parameters);
    }
}
