<?php

declare(strict_types=1);

namespace App\WebSockets;

use Illuminate\Redis\Connections\Connection;

/**
 * Tracks online users using Redis sorted sets.
 * A user is considered online if its score (last-seen timestamp) is
 * within the freshness window (e.g. 60 seconds).
 */
final class PresenceTracker
{
    /** @var array<int, string> */
    private array $fdToUser = [];

    public function __construct(private readonly Connection $redis)
    {
    }

    public function join(int $fd, string $userId): void
    {
        $this->fdToUser[$fd] = $userId;
        $this->redis->zadd('presence:online', ['CH'], time(), $userId);
        $this->redis->publish('presence', json_encode([
            'event' => 'user.online',
            'user_id' => $userId,
        ]));
    }

    public function leave(int $fd): void
    {
        $userId = $this->fdToUser[$fd] ?? null;
        if ($userId === null) {
            return;
        }

        unset($this->fdToUser[$fd]);
        $this->redis->zrem('presence:online', $userId);
        $this->redis->publish('presence', json_encode([
            'event' => 'user.offline',
            'user_id' => $userId,
        ]));
    }

    public function heartbeat(int $fd): void
    {
        if (isset($this->fdToUser[$fd])) {
            $this->redis->zadd('presence:online', ['XX'], time(), $this->fdToUser[$fd]);
        }
    }

    /** @return list<string> */
    public function onlineUsers(int $freshnessSeconds = 60): array
    {
        $since = time() - $freshnessSeconds;
        return $this->redis->zrangebyscore('presence:online', $since, '+inf');
    }
}
