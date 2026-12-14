<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class CorePlatformIntegrationService
{
    /**
     * Periksa status kesiapan integrasi Core Platform Yayasan secara jujur.
     * Tidak menebak endpoint eksternal dan tidak mengklaim terhubung bila dokumentasi/akses belum tersedia.
     *
     * @return array<string, mixed>
     */
    public function getIntegrationStatus(): array
    {
        $enabled = (bool) config('core_platform.enabled', false);
        $baseUrl = trim((string) config('core_platform.base_url', ''));
        $hasToken = trim((string) config('core_platform.api_token', '')) !== '';

        if (! $enabled || $baseUrl === '' || ! $hasToken) {
            return [
                'configured' => false,
                'status' => 'awaiting_documentation',
                'label' => 'Menunggu Dokumentasi & Kredensial Resmi',
                'message' => 'Integrasi API Core Platform belum diaktifkan karena dokumentasi resmi API, URL endpoint, dan kredensial akses belum tersedia. Tidak ada pertukaran data eksternal yang dijalankan.',
            ];
        }

        return [
            'configured' => true,
            'status' => 'configured',
            'label' => 'Terkonfigurasi (Siap Sinkronisasi Terotorisasi)',
            'message' => 'Konfigurasi environment Core Platform terdeteksi. Siap melakukan pertukaran data sesuai spesifikasi resmi.',
        ];
    }

    /**
     * Pengiriman permintaan API aman apabila konfigurasi resmi telah diaktifkan.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sendAuthorizedRequest(string $method, string $relativeEndpoint, array $payload = []): array
    {
        $status = $this->getIntegrationStatus();
        if (! $status['configured']) {
            return [
                'ok' => false,
                'status' => 'blocked_unconfigured',
                'message' => $status['message'],
            ];
        }

        $baseUrl = rtrim((string) config('core_platform.base_url'), '/');
        $token = (string) config('core_platform.api_token');
        $timeout = max(1, (int) config('core_platform.timeout', 10));
        $retryTimes = max(0, (int) config('core_platform.retry_times', 2));
        $url = $baseUrl.'/'.ltrim($relativeEndpoint, '/');

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->retry($retryTimes, 250)
                ->{strtolower($method)}($url, $payload);

            return [
                'ok' => $response->successful(),
                'http_status' => $response->status(),
                'data' => $response->json(),
            ];
        } catch (Throwable $e) {
            Log::warning('Core Platform API request failed', [
                'endpoint' => $relativeEndpoint,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 'connection_error',
                'message' => 'Gagal menghubungi Core Platform API.',
            ];
        }
    }
}
