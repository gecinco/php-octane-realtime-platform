<?php

declare(strict_types=1);

namespace App\Providers;

use App\WebSockets\Broadcaster;
use App\WebSockets\PresenceTracker;
use App\WebSockets\WebSocketHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\WorkerStarting;
use Swoole\Coroutine;

final class OctaneServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PresenceTracker::class, static function (Application $app): PresenceTracker {
            return new PresenceTracker(Redis::connection('default'));
        });

        $this->app->singleton(Broadcaster::class, static function (Application $app): Broadcaster {
            return new Broadcaster(Redis::connection('default'));
        });
    }

    public function boot(): void
    {
        $this->app['events']->listen(WorkerStarting::class, function (): void {
            $this->startRedisSubscriber();
        });
    }

    /**
     * Each worker starts a coroutine that subscribes to Redis Pub/Sub
     * and fans messages out to local WebSocket connections.
     */
    private function startRedisSubscriber(): void
    {
        if (! extension_loaded('swoole')) {
            return;
        }

        Coroutine::create(function (): void {
            /** @var Broadcaster $broadcaster */
            $broadcaster = app(Broadcaster::class);
            $server = app('swoole.server');

            Redis::connection('default')->psubscribe(['room:*'], function ($message, $channel) use ($broadcaster, $server): void {
                $room = substr($channel, strlen('room:'));
                $decoded = json_decode($message, true);
                if (is_array($decoded)) {
                    $broadcaster->deliverLocal($server, $room, $decoded);
                }
            });
        });
    }
}
