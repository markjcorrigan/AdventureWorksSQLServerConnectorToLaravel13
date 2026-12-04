<?php

return [
    // Laravel connection name (config/database.php) used when none is given.
    'connection' => env('SQLSRV_CONNECTOR_CONNECTION', 'sqlsrv'),

    // Connector::run(): total tries (including the first) and the wait before retry n (base * 2^(n-1)).
    'retry' => [
        'attempts' => (int) env('SQLSRV_CONNECTOR_ATTEMPTS', 3),
        'base_delay_ms' => (int) env('SQLSRV_CONNECTOR_DELAY_MS', 200),
    ],

    // Log every statement (connection, ms, bindings) through DB::listen. Bindings are logged in clear text.
    'query_log' => [
        'enabled' => (bool) env('QUERY_LOG', false),
        'channel' => env('QUERY_LOG_CHANNEL', 'query'),   // falls back to the default channel if it does not exist
        'slow_ms' => (int) env('QUERY_LOG_SLOW_MS', 250),
    ],

    // Persistent slow-statement log (JSON lines) that a UI can read. Statements at or above threshold_ms are kept;
    // the file is trimmed to its newest half when it grows past max_kb. Bindings are stored in clear text.
    'slow_log' => [
        'enabled' => (bool) env('SLOW_QUERY_LOG', false),
        'file' => env('SLOW_QUERY_FILE', storage_path('logs/slow-queries.jsonl')),
        'threshold_ms' => (int) env('SLOW_QUERY_MS', 100),
        'max_kb' => (int) env('SLOW_QUERY_MAX_KB', 1024),
    ],
];
