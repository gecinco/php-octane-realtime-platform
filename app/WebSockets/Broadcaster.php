<?php

declare(strict_types=1);

namespace App\WebSockets;

use Illuminate\Redis\Connections\Connection;
use Swoole\WebSocket\Server;

/**
 * Room-based broadcaster with Redis Pub/Sub fanout for multi-node.
 *
 * Locally (in-process) we keep fd -> rooms mapping for O(1) delivery.
 * Cross-node we publish the message to Redis, and each node receives it
 * through a subscriber coroutine and forwards to its own connections.
 */
final class Broadcaster
{
    /** @var array<string, array<int, true>> */
    private array $rooms = [];

    /** @var array<int, array<string, true>> */
    private array $fdRooms = [];

    public function __construct(private readonly Connection $redis)
    {
    }

    public function subscribeConnection(Server $server, int $fd, string $room): void
    {
        $this->rooms[$room][$fd] = true;
        $this->fdRooms[$fd][$room] = true;
    }

    public function unsubscribeConnection(int $fd, string $room): void
    {
        unset($this->rooms[$room][$fd], $this->fdRooms[$fd][$room]);
    }

    public function unsubscribeAll(int $fd): void
    {
        foreach ($this->fdRooms[$fd] ?? [] as $room => $_) {
            unset($this->rooms[$room][$fd]);
        }
        unset($this->fdRooms[$fd]);
    }

    /** @param array<string, mixed> $payload */
    public function publish(string $room, array $payload): void
    {
        $this->redis->publish("room:{$room}", json_encode([
            'room' => $room,
            'payload' => $payload,
            'origin' => gethostname(),
            'ts' => microtime(true),
        ]));
    }

    /**
     * Invoked by the Redis subscriber coroutine on every incoming message.
     *
     * @param array<string, mixed> $message
     */
    public function deliverLocal(Server $server, string $room, array $message): void
    {
        $json = json_encode(['event' => 'room.message', ...$message]);
        foreach ($this->rooms[$room] ?? [] as $fd => $_) {
            if ($server->isEstablished($fd)) {
                $server->push($fd, $json);
            }
        }
    }
}
