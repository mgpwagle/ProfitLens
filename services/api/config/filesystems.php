<?php

return [
    'default' => env('FILESYSTEM_DISK', 'private'),
    'private_disk' => env('PRIVATE_FILESYSTEM_DISK', 'private'),
    'disks' => [
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => true,
            'options' => array_filter([
                'ServerSideEncryption' => env('AWS_S3_SERVER_SIDE_ENCRYPTION', 'aws:kms'),
                'SSEKMSKeyId' => env('AWS_KMS_KEY_ID'),
            ]),
        ],
        'private' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'visibility' => 'private',
            'throw' => true,
            'serve' => false,
        ],
    ],
];
