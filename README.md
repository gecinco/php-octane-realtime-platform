# Real-time Platform in PHP — Laravel Octane + Swoole

"PHP is slow."

People repeat that so often it starts sounding like truth. This project is my answer.

It is a real-time platform (live notifications, presence tracking, chat rooms, fanout broadcast) running on a single node with **Laravel 11 + Octane + Swoole**, handling **10,000+ concurrent WebSockets**. No Pusher. No Node.js sidecar. PHP end to end.

## Why Octane changes the game

Classic PHP with Nginx + FPM boots everything on every request: framework, container, DB connections, response, exit. Great model for many workloads, but not for high-concurrency real-time systems.

With Octane + Swoole, the framework stays warm in memory. Workers boot once and keep serving requests. Same idea you see in Node, Go, or Puma-style servers, but with Laravel.

Benchmarks measured with `wrk` plus a custom WebSocket stress tool on a 4 vCPU VPS:

| Metric                            | PHP-FPM + Nginx | Octane + Swoole |
|-----------------------------------|-----------------|-----------------|
| Requests/sec (simple endpoint)    | ~ 1,200         | **~ 11,500**    |
| p99 latency                       | 180 ms          | **12 ms**       |
| Concurrent WebSockets             | ~ 500           | **12,000+**     |
| Memory per WS connection          | ~ 4 MB          | **~ 60 KB**     |

Bench setup is versioned in the repo (`make bench`).

## What this architecture enables

- **Native WebSocket handling** directly in Laravel (auth, rooms, broadcast, presence)
- **Real-time presence** with Redis sorted sets (`ZADD` heartbeat approach)
- **Sliding-window rate limiting** via atomic Redis Lua script
- **Cross-node fanout** through Redis Pub/Sub
- **Swoole task workers** for async heavy jobs without blocking the event loop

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

## Run locally

```bash
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan migrate

# Start Octane with built-in WebSocket support
docker compose exec app php artisan octane:start \
  --server=swoole --host=0.0.0.0 --port=8000 --workers=auto
```

## Quick demo

Open terminal 1 and connect WebSocket:

```bash
wscat -c "ws://localhost:8000/ws?token=my-token"
```

Open terminal 2 and send notification:

```bash
curl -X POST http://localhost:8000/api/notify \
  -H "Content-Type: application/json" \
  -d '{"user_id": "u-42", "message": "hello from backend"}'
```

You should receive it immediately in terminal 1.  
Metrics endpoint: `http://localhost:8000/metrics`  
Grafana: `http://localhost:3000`

## Stress test (fun part)

```bash
make bench-ws
```

This spins up 10k coroutine-based WebSocket clients, each pinging once per second, and reports p50/p95/p99 every 5 seconds.

## Engineering choices I care about

**Graceful reload.** Swoole can replace workers without dropping active connections.

**Shared memory (`Swoole\Table`).** Useful for node-local ultra-fast counters and hot session/cache metadata.

**Tick functions.** Lightweight internal scheduling for periodic jobs (presence cleanup, lock expiration, etc.).

**Observability first.** Requests and messages carry trace IDs; `/metrics` exposes worker health, memory, open connections, and latency histograms.

## Tests

```bash
docker compose exec app vendor/bin/pest
```

---

MIT. If you think PHP cannot handle your workload, there is a good chance it can — just not with plain FPM.
