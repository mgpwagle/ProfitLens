<?php

return [
    'enabled' => (bool) env('DOCUMENT_EXTRACTION_ENABLED', false),
    'endpoint' => env('DOCUMENT_EXTRACTION_ENDPOINT', ''),
    'token' => env('DOCUMENT_EXTRACTION_TOKEN', ''),
    'timeout' => (int) env('DOCUMENT_EXTRACTION_TIMEOUT', 90),
];
