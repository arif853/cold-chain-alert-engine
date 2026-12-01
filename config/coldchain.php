<?php

return [
    'future_tolerance_minutes' => 5,

    'rate_limits' => [
        'readings_per_minute' => (int) env('READINGS_RATE_LIMIT', 600), // per sensor key
        'readings_per_ip' => (int) env('READINGS_IP_RATE_LIMIT', 3000),
        'api_per_minute' => (int) env('API_RATE_LIMIT', 120),
    ],

    'queues' => ['readings' => 'readings', 'webhooks' => 'webhooks'],

    'webhooks' => [
        'timeout' => 5,
        'connect_timeout' => 3,
        // delay before retry 1..5 (seconds) => 1 initial attempt + 5 retries = 6 attempts
        'backoff' => [10, 60, 300, 1800, 7200],
        'allow_private' => (bool) env('WEBHOOK_ALLOW_PRIVATE', false), // true only for local dev
    ],

    'events' => ['alert.triggered', 'alert.resolved', 'sensor.offline'],
];
