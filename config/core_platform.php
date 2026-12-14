<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Core Platform Yayasan Putra Harapan Integration Config
    |--------------------------------------------------------------------------
    | Konfigurasi integrasi eksternal diambil sepenuhnya dari environment.
    | Tidak ada kredensial atau URL endpoint tebakan yang disimpan di source code.
    */
    'enabled' => (bool) env('CORE_PLATFORM_ENABLED', false),
    'base_url' => env('CORE_PLATFORM_BASE_URL'),
    'api_token' => env('CORE_PLATFORM_API_TOKEN'),
    'timeout' => (int) env('CORE_PLATFORM_TIMEOUT', 10),
    'retry_times' => (int) env('CORE_PLATFORM_RETRY_TIMES', 2),
];
