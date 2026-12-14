<?php

namespace App\Console\Commands;

use App\Services\MasterData\MasterDataApiService;
use Illuminate\Console\Command;

class TestMasterDataConnectionCommand extends Command
{
    protected $signature = 'masterdata:test-connection';

    protected $description = 'Uji koneksi REST API Master Data MDM (/units) secara aman tanpa mencetak token.';

    public function handle(MasterDataApiService $apiService): int
    {
        $config = $apiService->configurationStatus();

        $this->info('Base URL        : ' . ($config['base_url'] ?: '(belum diatur)'));
        $this->info('Token Status    : ' . ($config['token_configured'] ? 'TERKONFIGURASI' : 'KOSONG'));
        $this->info('Timeout         : ' . $config['timeout'] . ' detik');

        $result = $apiService->testConnection();

        $this->line('HTTP Status     : ' . ($result['http_status'] ?? '-'));
        $this->line('Status          : ' . ($result['ok'] ? 'BERHASIL' : 'GAGAL (' . ($result['error_type'] ?? 'error') . ')'));
        $this->line('Pesan           : ' . $result['message']);

        if ($result['ok']) {
            $this->line('Jumlah Data     : ' . $result['item_count']);
            $this->line('Field Terdeteksi: ' . (empty($result['fields']) ? '-' : implode(', ', $result['fields'])));
            $this->line('Top-Level Keys  : ' . (empty($result['raw_top_keys']) ? '-' : implode(', ', $result['raw_top_keys'])));

            if (! empty($result['pagination'])) {
                $this->line('Pagination      : page ' . ($result['pagination']['current_page'] ?? '-') . ' of ' . ($result['pagination']['last_page'] ?? '-'));
            }

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
