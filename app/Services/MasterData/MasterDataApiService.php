<?php

namespace App\Services\MasterData;

use App\Models\MasterDataSyncLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MasterDataApiService
{
    private const CACHE_STATUS_KEY = 'master_data_api.last_status';
    private const CACHE_LOGS_KEY = 'master_data_api.history_logs';

    /**
     * Kembalikan status konfigurasi tanpa pernah membocorkan nilai token asli.
     *
     * @return array{base_url: string, token_configured: bool, timeout: int}
     */
    public function configurationStatus(): array
    {
        $baseUrl = rtrim(trim((string) config('masterdata.base_url', '')), '/');
        $token = trim((string) config('masterdata.token', ''));
        $timeout = max(1, (int) config('masterdata.timeout', 30));

        return [
            'base_url' => $baseUrl,
            'token_configured' => $token !== '',
            'timeout' => $timeout,
            'sso_login_enabled' => (bool) config('masterdata.sso_login_enabled', true),
        ];
    }

    /**
     * Uji koneksi ke endpoint resmi GET /units dan simpan ringkasan hasil uji.
     *
     * @return array<string, mixed>
     */
    public function testConnection(): array
    {
        $result = $this->get('/units');
        $this->recordAudit($result, 'Tes Koneksi API (/units)');

        return $result;
    }

    /**
     * Ambil data unit pendidikan aktual dari GET /units (mendukung parameter query/pagination).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function fetchUnits(array $query = []): array
    {
        $result = $this->get('/units', $query);
        $this->recordAudit($result, 'Ambil Data Unit (/units)');

        return $result;
    }

    /**
     * Ambil seluruh halaman paginated dari endpoint REST API MDM.
     *
     * @param  array<string, mixed>  $query
     * @return array{ok: bool, endpoint: string, http_status: int|null, error_type: string|null, message: string, items: list<array<string, mixed>>, total_pages: int}
     */
    public function fetchAllPages(string $endpoint, array $query = [], int $perPage = 100): array
    {
        $allItems = [];
        $page = 1;
        $lastPage = 1;
        $lastHttpStatus = 200;

        do {
            $result = $this->get($endpoint, array_merge($query, [
                'page' => $page,
                'per_page' => $perPage,
            ]));

            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'endpoint' => '/' . ltrim($endpoint, '/'),
                    'http_status' => $result['http_status'] ?? null,
                    'error_type' => $result['error_type'] ?? 'api_error',
                    'message' => (string) ($result['message'] ?? 'Gagal mengambil data dari server MDM.'),
                    'items' => $allItems,
                    'total_pages' => max(0, $page - 1),
                ];
            }

            $lastHttpStatus = (int) ($result['http_status'] ?? 200);
            foreach ($result['items'] ?? [] as $row) {
                if (is_array($row)) {
                    $allItems[] = $row;
                }
            }

            $pagination = $result['pagination'] ?? null;
            $lastPage = is_array($pagination) && isset($pagination['last_page'])
                ? max(1, (int) $pagination['last_page'])
                : 1;

            $page++;
        } while ($page <= $lastPage && $page <= 100);

        return [
            'ok' => true,
            'endpoint' => '/' . ltrim($endpoint, '/'),
            'http_status' => $lastHttpStatus,
            'error_type' => null,
            'message' => sprintf('Berhasil mengambil %d data dari %s.', count($allItems), '/' . ltrim($endpoint, '/')),
            'items' => $allItems,
            'total_pages' => $lastPage,
        ];
    }

    /**
     * Ambil ringkasan kualitas data dari GET /data-quality.
     *
     * @return array<string, mixed>
     */
    public function fetchDataQuality(): array
    {
        $config = $this->configurationStatus();
        $token = trim((string) config('masterdata.token', ''));

        if ($config['base_url'] === '' || $token === '') {
            return ['ok' => false, 'data' => null, 'message' => 'Konfigurasi API MDM belum lengkap.'];
        }

        try {
            $response = $this->httpClient($token, $config['timeout'])
                ->get($config['base_url'] . '/data-quality');

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'http_status' => $response->status(),
                    'data' => null,
                    'message' => $this->formatHttpErrorMessage($response->status(), null),
                ];
            }

            $payload = $response->json();

            return [
                'ok' => true,
                'http_status' => $response->status(),
                'data' => is_array($payload['data'] ?? null) ? $payload['data'] : null,
                'timestamp' => $payload['timestamp'] ?? now()->toIso8601String(),
                'message' => 'Ringkasan kualitas data MDM berhasil dimuat.',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'data' => null,
                'message' => $this->redactToken($e->getMessage(), $token),
            ];
        }
    }

    /**
     * Autentikasi pengguna menggunakan POST /auth/login pada REST API MDM.
     *
     * @return array{ok: bool, http_status: int|null, error_type: string|null, message: string, token: string|null, user: array<string, mixed>|null}
     */
    public function authenticateUser(string $login, string $password, string $deviceName = 'sistem-akademik-web'): array
    {
        $config = $this->configurationStatus();
        if ($config['base_url'] === '') {
            return [
                'ok' => false,
                'http_status' => null,
                'error_type' => 'base_url_missing',
                'message' => 'MASTER_DATA_API_BASE_URL belum dikonfigurasi.',
                'token' => null,
                'user' => null,
            ];
        }

        try {
            $response = Http::acceptJson()
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->timeout($config['timeout'])
                ->post($config['base_url'] . '/auth/login', [
                    'login' => $login,
                    'password' => $password,
                    'device_name' => $deviceName,
                ]);

            $payload = $response->json();
            if (! $response->successful() || ! is_array($payload)) {
                $status = $response->status();
                $serverMsg = is_array($payload) && is_string($payload['message'] ?? null)
                    ? $payload['message']
                    : null;

                return [
                    'ok' => false,
                    'http_status' => $status,
                    'error_type' => $this->classifyHttpStatus($status),
                    'message' => $serverMsg ?? 'Username/email atau password tidak sesuai dengan data MDM.',
                    'token' => null,
                    'user' => null,
                ];
            }

            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $userToken = is_string($data['token'] ?? null) ? $data['token'] : null;
            $mdmUser = is_array($data['user'] ?? null) ? $data['user'] : null;

            if ($mdmUser === null) {
                return [
                    'ok' => false,
                    'http_status' => $response->status(),
                    'error_type' => 'invalid_payload',
                    'message' => 'Respons login MDM tidak memuat profil pengguna.',
                    'token' => null,
                    'user' => null,
                ];
            }

            return [
                'ok' => true,
                'http_status' => $response->status(),
                'error_type' => null,
                'message' => 'Autentikasi MDM berhasil.',
                'token' => $userToken,
                'user' => $mdmUser,
            ];
        } catch (ConnectionException $e) {
            Log::warning('MDM user login connection error', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'http_status' => null,
                'error_type' => 'connection_error',
                'message' => 'Server autentikasi MDM tidak dapat dihubungi saat ini.',
                'token' => null,
                'user' => null,
            ];
        } catch (Throwable $e) {
            Log::error('MDM user login unexpected error', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'http_status' => null,
                'error_type' => 'unexpected_error',
                'message' => 'Terjadi kesalahan saat memverifikasi akun ke MDM.',
                'token' => null,
                'user' => null,
            ];
        }
    }

    /**
     * Ambil profil akun login terkini dari GET /auth/me memakai user token.
     *
     * @return array<string, mixed>|null
     */
    public function fetchAuthenticatedUser(string $userToken): ?array
    {
        $config = $this->configurationStatus();
        if ($config['base_url'] === '' || trim($userToken) === '') {
            return null;
        }

        try {
            $response = $this->httpClient($userToken, $config['timeout'])
                ->get($config['base_url'] . '/auth/me');

            if (! $response->successful()) {
                return null;
            }

            $payload = $response->json();

            return is_array($payload['data'] ?? null) ? $payload['data'] : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Cabut token sesi pengguna di MDM via POST /auth/logout.
     */
    public function logoutUserToken(string $userToken): void
    {
        $config = $this->configurationStatus();
        if ($config['base_url'] === '' || trim($userToken) === '') {
            return;
        }

        try {
            $this->httpClient($userToken, min($config['timeout'], 8))
                ->post($config['base_url'] . '/auth/logout');
        } catch (Throwable $e) {
            Log::info('MDM logout notice (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Eksekusi GET request terpusat menuju REST API Master Data MDM.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $endpoint, array $query = []): array
    {
        $config = $this->configurationStatus();
        $token = trim((string) config('masterdata.token', ''));
        $normalizedEndpoint = '/' . ltrim($endpoint, '/');
        $checkedAt = now()->toIso8601String();

        if ($config['base_url'] === '') {
            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'base_url_missing',
                message: 'MASTER_DATA_API_BASE_URL belum dikonfigurasi pada file .env.',
                checkedAt: $checkedAt
            );
        }

        if ($token === '') {
            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'token_missing',
                message: 'MASTER_DATA_API_TOKEN pada file .env masih kosong. Masukkan API Token resmi dari MDM lalu jalankan php artisan config:clear.',
                checkedAt: $checkedAt
            );
        }

        $url = $config['base_url'] . $normalizedEndpoint;

        try {
            /** @var Response $response */
            $response = $this->httpClient($token, $config['timeout'])
                ->get($url, $query);

            if (! $response->successful()) {
                $status = $response->status();
                $body = $response->json();
                $serverMessage = is_array($body) && is_string($body['message'] ?? null)
                    ? $this->redactToken($body['message'], $token)
                    : null;

                return $this->failureResult(
                    endpoint: $normalizedEndpoint,
                    httpStatus: $status,
                    errorType: $this->classifyHttpStatus($status),
                    message: $this->formatHttpErrorMessage($status, $serverMessage),
                    checkedAt: $checkedAt
                );
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                return $this->failureResult(
                    endpoint: $normalizedEndpoint,
                    httpStatus: $response->status(),
                    errorType: 'invalid_json',
                    message: 'Server API mengembalikan respons non-JSON yang tidak dapat diparsing.',
                    checkedAt: $checkedAt
                );
            }

            $extracted = $this->extractItemsAndMeta($payload);

            return [
                'ok' => true,
                'endpoint' => $normalizedEndpoint,
                'http_status' => $response->status(),
                'error_type' => null,
                'message' => 'Koneksi berhasil dan data JSON diterima dari server Master Data.',
                'checked_at' => $checkedAt,
                'item_count' => count($extracted['items']),
                'failed_count' => 0,
                'items' => $extracted['items'],
                'fields' => $extracted['fields'],
                'raw_top_keys' => array_values(array_map('strval', array_keys($payload))),
                'pagination' => $extracted['pagination'],
                'metadata' => $extracted['metadata'],
            ];
        } catch (ConnectionException $e) {
            $safeMessage = $this->redactToken($e->getMessage(), $token);
            $isTimeout = Str::contains(strtolower($safeMessage), ['timed out', 'timeout', 'curl error 28']);

            Log::warning('Master Data API connection failure', [
                'endpoint' => $normalizedEndpoint,
                'timeout' => $isTimeout,
                'error' => $safeMessage,
            ]);

            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: $isTimeout ? 'timeout' : 'connection_error',
                message: $isTimeout
                    ? sprintf('Koneksi ke server Master Data melebihi batas waktu (%d detik).', $config['timeout'])
                    : 'Tidak dapat terhubung ke server Master Data. Periksa jaringan, DNS, atau status server.',
                checkedAt: $checkedAt
            );
        } catch (Throwable $e) {
            $safeMessage = $this->redactToken($e->getMessage(), $token);

            Log::error('Unexpected Master Data API error', [
                'endpoint' => $normalizedEndpoint,
                'error' => $safeMessage,
            ]);

            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'unexpected_error',
                message: 'Terjadi kesalahan internal saat memproses permintaan ke API Master Data.',
                checkedAt: $checkedAt
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $endpoint, array $payload = []): array
    {
        return $this->sendWriteRequest('POST', $endpoint, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function put(string $endpoint, array $payload = []): array
    {
        return $this->sendWriteRequest('PUT', $endpoint, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function patch(string $endpoint, array $payload = []): array
    {
        return $this->sendWriteRequest('PATCH', $endpoint, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $endpoint): array
    {
        return $this->sendWriteRequest('DELETE', $endpoint, []);
    }

    /**
     * Eksekusi POST / PUT / PATCH / DELETE JSON menuju REST API Master Data MDM.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sendWriteRequest(string $method, string $endpoint, array $payload = []): array
    {
        $config = $this->configurationStatus();
        $token = trim((string) config('masterdata.token', ''));
        $normalizedEndpoint = '/' . ltrim($endpoint, '/');
        $checkedAt = now()->toIso8601String();
        $httpMethod = strtoupper($method);

        if ($config['base_url'] === '') {
            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'base_url_missing',
                message: 'MASTER_DATA_API_BASE_URL belum dikonfigurasi pada file .env.',
                checkedAt: $checkedAt
            );
        }

        if ($token === '') {
            return $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'token_missing',
                message: 'MASTER_DATA_API_TOKEN pada file .env masih kosong.',
                checkedAt: $checkedAt
            );
        }

        $url = $config['base_url'] . $normalizedEndpoint;

        try {
            $client = $this->httpClient($token, $config['timeout']);
            $options = $httpMethod === 'DELETE' && $payload === [] ? [] : ['json' => $payload];

            /** @var Response $response */
            $response = $client->send($httpMethod, $url, $options);
            $body = $response->json();

            if (! $response->successful()) {
                $status = $response->status();
                $serverMessage = is_array($body) && is_string($body['message'] ?? null)
                    ? $this->redactToken($body['message'], $token)
                    : null;
                $errors = is_array($body) && is_array($body['errors'] ?? null)
                    ? $body['errors']
                    : [];

                $failure = $this->failureResult(
                    endpoint: $normalizedEndpoint,
                    httpStatus: $status,
                    errorType: $this->classifyHttpStatus($status),
                    message: $this->formatHttpErrorMessage($status, $serverMessage),
                    checkedAt: $checkedAt
                );
                $failure['errors'] = $errors;
                $failure['server_message'] = $serverMessage;

                return $failure;
            }

            $data = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : (is_array($body) ? $body : []);

            return [
                'ok' => true,
                'endpoint' => $normalizedEndpoint,
                'http_status' => $response->status(),
                'error_type' => null,
                'message' => is_array($body) && is_string($body['message'] ?? null)
                    ? $body['message']
                    : 'Operasi pada server Master Data berhasil.',
                'checked_at' => $checkedAt,
                'data' => $data,
                'errors' => [],
            ];
        } catch (ConnectionException $e) {
            $safeMessage = $this->redactToken($e->getMessage(), $token);
            Log::warning('Master Data API write connection failure', [
                'method' => $httpMethod,
                'endpoint' => $normalizedEndpoint,
                'error' => $safeMessage,
            ]);

            $failure = $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'connection_error',
                message: 'Tidak dapat terhubung ke server Master Data. Perubahan belum tersimpan.',
                checkedAt: $checkedAt
            );
            $failure['errors'] = [];

            return $failure;
        } catch (Throwable $e) {
            $safeMessage = $this->redactToken($e->getMessage(), $token);
            Log::error('Unexpected Master Data API write error', [
                'method' => $httpMethod,
                'endpoint' => $normalizedEndpoint,
                'error' => $safeMessage,
            ]);

            $failure = $this->failureResult(
                endpoint: $normalizedEndpoint,
                httpStatus: null,
                errorType: 'unexpected_error',
                message: 'Terjadi kesalahan saat mengirim perubahan ke server Master Data.',
                checkedAt: $checkedAt
            );
            $failure['errors'] = [];

            return $failure;
        }
    }

    /**
     * Ubah error API MDM (422 atau error umum) menjadi ValidationException agar tampil rapi di form Inertia.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, string>  $fieldMap
     */
    public function throwValidationException(array $result, array $fieldMap = [], string $fallbackField = 'error'): never
    {
        $rawErrors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $mapped = [];

        foreach ($rawErrors as $apiField => $messages) {
            $targetField = $fieldMap[(string) $apiField] ?? (string) $apiField;
            $list = is_array($messages) ? array_values(array_map('strval', $messages)) : [(string) $messages];
            if ($list !== []) {
                $mapped[$targetField] = array_merge($mapped[$targetField] ?? [], $list);
            }
        }

        if ($mapped === []) {
            $message = (string) ($result['server_message'] ?? $result['message'] ?? 'Permintaan ke server Master Data gagal.');
            $mapped[$fallbackField] = [$message];
        }

        throw ValidationException::withMessages($mapped);
    }

    /**
     * Kembalikan status pemeriksaan terakhir & riwayat tes koneksi/pengambilan data.
     *
     * @return array{last_status: array<string, mixed>|null, logs: list<array<string, mixed>>}
     */
    public function getAuditSummary(): array
    {
        if (Schema::hasTable('master_data_sync_logs')) {
            $dbLogs = MasterDataSyncLog::query()
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(fn (MasterDataSyncLog $log): array => [
                    'action' => $log->action,
                    'ok' => $log->ok,
                    'endpoint' => $log->endpoint,
                    'http_status' => $log->http_status,
                    'error_type' => $log->error_type,
                    'message' => $log->message,
                    'item_count' => $log->item_count,
                    'synced_count' => $log->synced_count,
                    'failed_count' => $log->failed_count,
                    'fields' => $log->details['fields'] ?? [],
                    'raw_top_keys' => $log->details['raw_top_keys'] ?? [],
                    'pagination' => $log->details['pagination'] ?? null,
                    'checked_at' => $log->checked_at?->toIso8601String() ?? now()->toIso8601String(),
                ])
                ->all();

            if ($dbLogs !== []) {
                return [
                    'last_status' => Cache::get(self::CACHE_STATUS_KEY) ?? $dbLogs[0],
                    'logs' => $dbLogs,
                ];
            }
        }

        return [
            'last_status' => Cache::get(self::CACHE_STATUS_KEY),
            'logs' => Cache::get(self::CACHE_LOGS_KEY, []),
        ];
    }

    /**
     * Catat ringkasan audit API/sinkronisasi ke cache & tabel master_data_sync_logs (tanpa token).
     *
     * @param  array<string, mixed>  $result
     */
    public function recordAudit(array $result, string $actionLabel, ?int $initiatedBy = null): void
    {
        $summary = [
            'action' => $actionLabel,
            'ok' => (bool) ($result['ok'] ?? false),
            'endpoint' => $result['endpoint'] ?? '/units',
            'http_status' => $result['http_status'] ?? null,
            'error_type' => $result['error_type'] ?? null,
            'message' => $result['message'] ?? '',
            'item_count' => (int) ($result['item_count'] ?? 0),
            'synced_count' => (int) ($result['synced_count'] ?? ($result['item_count'] ?? 0)),
            'failed_count' => (int) ($result['failed_count'] ?? 0),
            'fields' => $result['fields'] ?? [],
            'raw_top_keys' => $result['raw_top_keys'] ?? [],
            'pagination' => $result['pagination'] ?? null,
            'checked_at' => $result['checked_at'] ?? now()->toIso8601String(),
        ];

        Cache::forever(self::CACHE_STATUS_KEY, $summary);

        $logs = Cache::get(self::CACHE_LOGS_KEY, []);
        if (! is_array($logs)) {
            $logs = [];
        }

        array_unshift($logs, $summary);
        Cache::forever(self::CACHE_LOGS_KEY, array_slice($logs, 0, 15));

        if (Schema::hasTable('master_data_sync_logs')) {
            MasterDataSyncLog::query()->create([
                'action' => Str::limit($summary['action'], 120, ''),
                'endpoint' => Str::limit((string) $summary['endpoint'], 120, ''),
                'ok' => $summary['ok'],
                'http_status' => $summary['http_status'],
                'error_type' => $summary['error_type'],
                'message' => $summary['message'],
                'item_count' => $summary['item_count'],
                'synced_count' => $summary['synced_count'],
                'failed_count' => $summary['failed_count'],
                'details' => [
                    'fields' => $summary['fields'],
                    'raw_top_keys' => $summary['raw_top_keys'],
                    'pagination' => $summary['pagination'],
                    'breakdown' => $result['breakdown'] ?? null,
                ],
                'initiated_by' => $initiatedBy,
                'checked_at' => now(),
            ]);
        }
    }

    private function httpClient(string $token, int $timeout): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->timeout($timeout);
    }

    /**
     * @return array<string, mixed>
     */
    private function failureResult(
        string $endpoint,
        ?int $httpStatus,
        string $errorType,
        string $message,
        string $checkedAt
    ): array {
        return [
            'ok' => false,
            'endpoint' => $endpoint,
            'http_status' => $httpStatus,
            'error_type' => $errorType,
            'message' => $message,
            'checked_at' => $checkedAt,
            'item_count' => 0,
            'failed_count' => 1,
            'items' => [],
            'fields' => [],
            'raw_top_keys' => [],
            'pagination' => null,
            'metadata' => null,
        ];
    }

    private function classifyHttpStatus(int $status): string
    {
        return match (true) {
            $status === 401 => 'unauthorized',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 422 => 'validation_error',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'server_error',
            default => 'http_error',
        };
    }

    private function formatHttpErrorMessage(int $status, ?string $serverMessage): string
    {
        $base = match ($status) {
            401 => 'Autentikasi ditolak (HTTP 401): Token API tidak valid, kedaluwarsa, atau tidak diterima server MDM.',
            403 => 'Akses ditolak (HTTP 403): Token tidak memiliki izin mengakses endpoint ini.',
            404 => 'Endpoint tidak ditemukan (HTTP 404): Periksa kembali URL endpoint API Master Data.',
            422 => 'Parameter request tidak valid (HTTP 422): Format atau parameter permintaan ditolak server.',
            429 => 'Batas permintaan terlampaui (HTTP 429): Terlalu banyak request dalam waktu singkat.',
            default => $status >= 500
                ? sprintf('Kesalahan server Master Data (HTTP %d).', $status)
                : sprintf('Permintaan ke API Master Data gagal dengan status HTTP %d.', $status),
        };

        return $serverMessage !== null && $serverMessage !== ''
            ? $base . ' Detail server: ' . $serverMessage
            : $base;
    }

    /**
     * @param  array<string|int, mixed>  $payload
     * @return array{items: list<array<string, mixed>>, fields: list<string>, pagination: array<string, mixed>|null, metadata: array<string, mixed>|null}
     */
    private function extractItemsAndMeta(array $payload): array
    {
        $items = [];
        if (array_is_list($payload)) {
            $items = array_values(array_filter($payload, 'is_array'));
        } elseif (isset($payload['data']) && is_array($payload['data'])) {
            $items = array_is_list($payload['data'])
                ? array_values(array_filter($payload['data'], 'is_array'))
                : [$payload['data']];
        } elseif (isset($payload['units']) && is_array($payload['units'])) {
            $items = array_values(array_filter($payload['units'], 'is_array'));
        }

        $fields = [];
        if ($items !== []) {
            $fields = array_values(array_map('strval', array_keys($items[0])));
        }

        $pagination = null;
        if (isset($payload['meta']) && is_array($payload['meta'])) {
            $pagination = [
                'current_page' => $payload['meta']['current_page'] ?? null,
                'last_page' => $payload['meta']['last_page'] ?? null,
                'per_page' => $payload['meta']['per_page'] ?? null,
                'total' => $payload['meta']['total'] ?? null,
            ];
        } elseif (isset($payload['current_page'])) {
            $pagination = [
                'current_page' => $payload['current_page'] ?? null,
                'last_page' => $payload['last_page'] ?? null,
                'per_page' => $payload['per_page'] ?? null,
                'total' => $payload['total'] ?? null,
            ];
        }

        $metadata = is_array($payload['meta'] ?? null) ? $payload['meta'] : null;

        return [
            'items' => $items,
            'fields' => $fields,
            'pagination' => $pagination,
            'metadata' => $metadata,
        ];
    }

    private function redactToken(string $text, string $token): string
    {
        if ($token === '') {
            return $text;
        }

        return str_replace($token, '[REDACTED]', $text);
    }
}
