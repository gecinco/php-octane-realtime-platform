# Real-time messaging in PHP with Laravel Octane and Swoole

How do you deliver a message to users connected to different WebSocket servers? This project explores a PHP implementation with Swoole workers, Redis messaging and presence tracking.

**Project status** — The repository contains application components, Docker configuration, a unit test and a stress client. It requires integration into a Laravel 11 application. The root artisan entry point and Laravel bootstrap directory are absent, so the Docker image cannot start Octane from this checkout alone.

## Code tour

| Component | What to inspect |
| --- | --- |
| [WebSocket handler](app/WebSockets/WebSocketHandler.php) | Connection lifecycle and incoming messages |
| [Broadcaster](app/WebSockets/Broadcaster.php) | How messages reach connected clients |
| [Presence tracker](app/WebSockets/PresenceTracker.php) | Tracking active users |
| [Sliding-window rate limiter](app/Services/SlidingWindowRateLimiter.php) | Counting requests within a moving time window |
| [Unit test](tests/Unit/SlidingWindowRateLimiterTest.php) | Requests below and above the limit |

## Why long-lived workers?

Octane keeps the Laravel application in memory between requests. That saves repeated startup work but makes the lifetime of application state important. Connection state can be local to a worker, while presence across servers needs a shared store.

## High-level design

```
          +------------------------------------------+
          |             Load Balancer                |
          |      (sticky by Socket-Id for WS)        |
          +----------------+-------------------------+
                           | 
          +----------------+----------------+
          |                                 |
   +------+--------+                 +------+--------+   ... N
   | Octane Node 1 |                 | Octane Node 2 |
   | HTTP + WS     |                 | HTTP + WS     |
   +---+--------+--+                 +---+--------+--+
       |        |                        |        |
       v        v                        v        v
   +--------+   +--------------------+   +--------------------+
   | Redis  |   | PostgreSQL         |   | Prometheus/Grafana |
   |Pub/Sub |   | state + analytics  |   | observability      |
   +--------+   +--------------------+   +--------------------+
```

The key to horizontal WS scaling is Redis in the middle: one node publishes, all nodes receive, each node pushes to its own connected clients.

## Stack

- PHP 8.3, Laravel 11, Octane 2
- Swoole 5 (`SWOOLE_HOOK_ALL`)
- Redis 7 (Pub/Sub, presence, rate-limit)
- PostgreSQL 16
- Prometheus + Grafana
- Pest + PHPStan level 9

## Integration checklist

1. Start from a Laravel 11 application with Octane and Swoole. Review [Composer dependencies](composer.json) and merge the application code, routes and configuration into the host project.
2. Register the required providers and WebSocket callbacks. Check the Redis and database settings against [Compose](docker-compose.yml) and configure the local environment.
3. Install dependencies and verify that the host application can boot before using the commands in the [Makefile](Makefile). The [Dockerfile](docker/Dockerfile) already starts Octane as its default command.
4. Exercise the rate limiter in the host test environment. Verify WebSocket connection, authentication and message delivery before attempting load tests.

## Benchmark notes

The original project notes report the following approximate results from a 4 vCPU VPS using wrk and a custom WebSocket client. The table is historical. The current checkout does not include the full baseline setup or raw measurements needed to reproduce the comparison.

| Metric                            | PHP-FPM + Nginx | Octane + Swoole |
|-----------------------------------|-----------------|-----------------|
| Requests/sec (simple endpoint)    | ~ 1,200         | **~ 11,500**    |
| p99 latency                       | 180 ms          | **12 ms**       |
| Concurrent WebSockets             | ~ 500           | **12,000+**     |
| Memory per WS connection          | ~ 4 MB          | **~ 60 KB**     |

The [WebSocket stress client](benchmarks/ws_stress.php) samples ping round-trip latency and reports p50, p95 and p99. Requested client count and sustained simultaneous connections are different measurements. For a reproducible test, record successful connections, errors, duration, worker count and hardware alongside latency.

## License

MIT
