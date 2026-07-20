<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\SlidingWindowRateLimiter;
use App\WebSockets\Broadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController
{
    public function __construct(
        private readonly Broadcaster $broadcaster,
        private readonly SlidingWindowRateLimiter $rateLimiter,
    ) {
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'string'],
            'message' => ['required', 'string', 'max:2000'],
            'level' => ['sometimes', 'in:info,warning,critical'],
        ]);

        $rate = $this->rateLimiter->hit(
            key: "notify:{$data['user_id']}",
            limit: 30,
            windowMs: 60_000,
        );

        if (! $rate['allowed']) {
            return new JsonResponse([
                'error' => 'rate_limited',
                'retry_after_ms' => $rate['retry_after_ms'],
            ], 429);
        }

        $this->broadcaster->publish("user.{$data['user_id']}", [
            'message' => $data['message'],
            'level' => $data['level'] ?? 'info',
            'ts' => microtime(true),
        ]);

        return new JsonResponse(['status' => 'queued'], 202);
    }
}
