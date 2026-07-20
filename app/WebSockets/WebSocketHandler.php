<?php

declare(strict_types=1);

namespace App\WebSockets;

use Illuminate\Support\Facades\Log;
use Swoole\Http\Request;
use Swoole\WebSocket\Frame;
use Swoole\WebSocket\Server;

/**
 * Central WebSocket handler.
 *
 * Runs inside an Octane/Swoole worker. All state is kept either in
 * Swoole\Table (per-worker shared memory) or in Redis (cross-node).
 */
final class WebSocketHandler
{
    public function __construct(
        private readonly PresenceTracker $presence,
        private readonly Broadcaster $broadcaster,
    ) {
    }

    public function onOpen(Server $server, Request $request): void
    {
        $userId = $this->authenticate($request);
        if ($userId === null) {
            $server->disconnect($request->fd, 4001, 'unauthenticated');
            return;
        }

        $this->presence->join($request->fd, $userId);
        $this->broadcaster->subscribeConnection($server, $request->fd, "user.{$userId}");

        $server->push($request->fd, json_encode([
            'event' => 'welcome',
            'user_id' => $userId,
        ]));
    }

    public function onMessage(Server $server, Frame $frame): void
    {
        $payload = json_decode($frame->data, true);
        if (! is_array($payload) || ! isset($payload['action'])) {
            return;
        }

        match ($payload['action']) {
            'ping' => $server->push($frame->fd, json_encode(['event' => 'pong'])),
            'join' => $this->broadcaster->subscribeConnection($server, $frame->fd, (string) $payload['room']),
            'leave' => $this->broadcaster->unsubscribeConnection($frame->fd, (string) $payload['room']),
            'broadcast' => $this->broadcaster->publish(
                (string) $payload['room'],
                (array) $payload['data'],
            ),
            default => Log::warning('Unknown WebSocket action', $payload),
        };
    }

    public function onClose(Server $server, int $fd): void
    {
        $this->presence->leave($fd);
        $this->broadcaster->unsubscribeAll($fd);
    }

    private function authenticate(Request $request): ?string
    {
        $token = $request->header['authorization'] ?? $request->get['token'] ?? null;
        if ($token === null) {
            return null;
        }

        return 'u-' . substr(hash('sha256', $token), 0, 8);
    }
}
