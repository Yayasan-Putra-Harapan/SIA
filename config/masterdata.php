<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Konfigurasi REST API Master Data MDM Yayasan Pendidikan Putra Harapan
    |--------------------------------------------------------------------------
    | Seluruh kredensial wajib disimpan pada file .env. Jangan pernah
    | menuliskan API Token secara langsung pada kode sumber atau frontend.
    */
    'base_url' => env('MASTER_DATA_API_BASE_URL', 'https://mdm.putraharapan.my.id/api/v1'),
    'token' => env('MASTER_DATA_API_TOKEN'),
    'timeout' => (int) env('MASTER_DATA_API_TIMEOUT', 30),
    'sso_login_enabled' => (bool) env('MASTER_DATA_SSO_LOGIN_ENABLED', true),
];
