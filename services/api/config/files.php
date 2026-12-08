<?php

return [
    'scan' => [
        'driver' => env('FILE_SCAN_DRIVER', env('APP_ENV') === 'production' ? 'clamav' : 'disabled'),
        'host' => env('FILE_SCAN_HOST', '127.0.0.1'),
        'port' => (int) env('FILE_SCAN_PORT', 3310),
        'timeout' => (int) env('FILE_SCAN_TIMEOUT', 10),
    ],
    'retention' => [
        'quarantine_days' => (int) env('FILE_QUARANTINE_RETENTION_DAYS', 7),
        'deleted_days' => (int) env('FILE_DELETED_RETENTION_DAYS', 30),
    ],
];
