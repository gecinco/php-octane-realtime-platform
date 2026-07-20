<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Redis\Connections\Connection;

/**
 * Atomic sliding-window rate limiter implemented with a Redis Lua script.
 *
 * Benefits over the token bucket / fixed window:
 *   - Perfectly fair across window boundaries
 *   - Single round-trip, single atomic operation (Lua)
 *   - No race conditions, no double-counting
 */
final class SlidingWindowRateLimiter
{
    private const LUA = <<<'LUA'
        local key      = KEYS[1]
        local now      = tonumber(ARGV[1])
        local window   = tonumber(ARGV[2])
        local limit    = tonumber(ARGV[3])
        local member   = ARGV[4]

        redis.call('ZREMRANGEBYSCORE', key, 0, now - window)
        local count = redis.call('ZCARD', key)

        if count >= limit then
            return { 0, count, redis.call('PTTL', key) }
        end

        redis.call('ZADD', key, now, member)
        redis.call('PEXPIRE', key, window)
        return { 1, count + 1, window }
    LUA;

    public function __construct(private readonly Connection $redis)
    {
    }

    /**
     * @return array{allowed: bool, count: int, retry_after_ms: int}
     */
    public function hit(string $key, int $limit, int $windowMs): array
    {
        $nowMs = (int) (microtime(true) * 1000);
        $member = uniqid('', true);

        /** @var array{0:int,1:int,2:int} $result */
        $result = $this->redis->eval(self::LUA, 1, $key, $nowMs, $windowMs, $limit, $member);

        return [
            'allowed' => (bool) $result[0],
            'count' => (int) $result[1],
            'retry_after_ms' => (int) $result[2],
        ];
    }
}
