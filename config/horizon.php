<?php

use Illuminate\Support\Str;

return [
    'domain'  => null,
    'path'    => 'horizon',
    'driver'  => 'redis',
    'use'     => 'horizon',
    'prefix'  => env('HORIZON_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'),
    'middleware' => ['web'],
    'waits'   => ['redis:default' => 60],
    'trim'    => [
        'recent'        => 60,
        'pending'       => 60,
        'completed'     => 60,
        'recent_failed' => 10080,
        'failed'        => 10080,
        'monitored'     => 10080,
    ],
    'silenced' => [],
    'metrics'  => [
        'trim_snapshots' => [
            'job'   => 24,
            'queue' => 24,
        ],
    ],
    'fast_termination' => false,
    'memory_limit' => 64,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Two supervisor groups:
    |   - critical  -> handles emails + notifications (high worker count)
    |   - analytics -> handles dashboard cache + webhooks (lower count, can lag)
    |
    | Balance strategy: "auto" lets Horizon scale workers per queue backlog,
    | which suits a flash-sale burst where the emails queue spikes suddenly.
    |
    */
    'environments' => [
        'production' => [
            'supervisor-critical' => [
                'connection'   => 'redis',
                'queue'        => ['emails', 'notifications'],
                'balance'      => 'auto',
                'minProcesses' => 5,
                'maxProcesses' => 20,
                'balanceMaxShift'   => 1,
                'balanceCooldown'   => 3,
                'tries'        => 3,
                'timeout'      => 60,
                'nice'         => 0,
            ],
            'supervisor-analytics' => [
                'connection'   => 'redis',
                'queue'        => ['analytics', 'default'],
                'balance'      => 'auto',
                'minProcesses' => 2,
                'maxProcesses' => 10,
                'balanceMaxShift'   => 1,
                'balanceCooldown'   => 3,
                'tries'        => 3,
                'timeout'      => 60,
                'nice'         => 10,
            ],
        ],
        'local' => [
            'supervisor-critical' => [
                'connection'   => 'redis',
                'queue'        => ['emails', 'notifications'],
                'balance'      => 'simple',
                'processes'    => 3,
                'tries'        => 3,
            ],
            'supervisor-analytics' => [
                'connection'   => 'redis',
                'queue'        => ['analytics', 'default'],
                'balance'      => 'simple',
                'processes'    => 2,
                'tries'        => 3,
            ],
        ],
    ],
];
