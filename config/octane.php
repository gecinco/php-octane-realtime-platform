<?php

declare(strict_types=1);

return [
    'server' => env('OCTANE_SERVER', 'swoole'),
    'https' => env('OCTANE_HTTPS', false),

    'listeners' => [
        \Laravel\Octane\Events\WorkerStarting::class => [
            \App\Providers\OctaneServiceProvider::class,
        ],
    ],

    'warm' => [
        \Illuminate\Database\ConnectionInterface::class,
        \App\WebSockets\Broadcaster::class,
        \App\WebSockets\PresenceTracker::class,
    ],

    'swoole' => [
        'options' => [
            'log_level' => SWOOLE_LOG_INFO,
            'worker_num' => (int) env('OCTANE_WORKERS', swoole_cpu_num() * 2),
            'task_worker_num' => (int) env('OCTANE_TASK_WORKERS', swoole_cpu_num()),
            'max_request' => 10_000,
            'open_websocket_protocol' => true,
            'enable_coroutine' => true,
            'hook_flags' => SWOOLE_HOOK_ALL,
            'http_compression' => true,
            'buffer_output_size' => 10 * 1024 * 1024,
        ],
    ],

    'cache' => [
        'rows' => 1000,
        'bytes' => 10_000,
    ],

    'tables' => [
        'rate_limits:1000' => [
            'count' => 'int',
            'last_hit' => 'int',
        ],
    ],
];
