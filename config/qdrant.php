<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Default Qdrant Connection
    |--------------------------------------------------------------------------
    |
    | Default connection for Qdrant operations.
    |
    */

    'default' => env('QDRANT_CONNECTION', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Qdrant Connections
    |--------------------------------------------------------------------------
    |
    | Configure multiple Qdrant instances for sync operations.
    |
    */

    'connections' => [
        'local' => [
            'host' => env('QDRANT_HOST', 'localhost'),
            'port' => (int) env('QDRANT_PORT', 6333),
            'api_key' => env('QDRANT_API_KEY'),
            'secure' => (bool) env('QDRANT_SECURE', false),
        ],

        'remote' => [
            'host' => env('QDRANT_REMOTE_HOST', 'localhost'),
            'port' => (int) env('QDRANT_REMOTE_PORT', 6333),
            'api_key' => env('QDRANT_REMOTE_API_KEY'),
            'secure' => (bool) env('QDRANT_REMOTE_SECURE', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Batch Configuration
    |--------------------------------------------------------------------------
    |
    | Configure batch sizes for import/export/sync operations.
    |
    */

    'batch_size' => (int) env('QDRANT_BATCH_SIZE', 100),

    /*
    |--------------------------------------------------------------------------
    | Timeout Configuration
    |--------------------------------------------------------------------------
    |
    | HTTP timeout for Qdrant API requests (in seconds).
    |
    */

    'timeout' => (int) env('QDRANT_TIMEOUT', 30),
];
