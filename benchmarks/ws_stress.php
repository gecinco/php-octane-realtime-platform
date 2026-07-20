<?php

declare(strict_types=1);

/**
 * Coroutine-based WebSocket load generator.
 *
 * Usage:
 *   docker compose exec app php benchmarks/ws_stress.php 10000
 *
 * Spins up N concurrent WebSocket clients, each sending one message/sec
 * and measuring the round-trip latency. Prints p50/p95/p99 every 5s.
 */

use Swoole\Coroutine;
use Swoole\Coroutine\Http\Client;

require __DIR__ . '/../vendor/autoload.php';

$total = (int) ($argv[1] ?? 1_000);
$host = $argv[2] ?? '127.0.0.1';
$port = (int) ($argv[3] ?? 8000);

$latenciesMs = [];

Coroutine\run(function () use ($total, $host, $port, &$latenciesMs): void {
    for ($i = 0; $i < $total; $i++) {
        Coroutine::create(function () use ($host, $port, $i, &$latenciesMs): void {
            $client = new Client($host, $port);
            $client->setHeaders(['Authorization' => 'bench-token-' . $i]);

            if (! $client->upgrade('/ws')) {
                return;
            }

            while (true) {
                $start = microtime(true);
                $client->push(json_encode(['action' => 'ping']));
                $frame = $client->recv(5);

                if ($frame === false || $frame === '') {
                    return;
                }

                $latenciesMs[] = (microtime(true) - $start) * 1000;
                Coroutine::sleep(1);
            }
        });
    }

    Coroutine::create(function () use (&$latenciesMs): void {
        while (true) {
            Coroutine::sleep(5);
            if (count($latenciesMs) === 0) {
                continue;
            }

            sort($latenciesMs);
            $n = count($latenciesMs);
            printf(
                "[samples=%d] p50=%.2fms  p95=%.2fms  p99=%.2fms\n",
                $n,
                $latenciesMs[(int) ($n * 0.50)],
                $latenciesMs[(int) ($n * 0.95)],
                $latenciesMs[(int) ($n * 0.99)],
            );
            $latenciesMs = [];
        }
    });
});
