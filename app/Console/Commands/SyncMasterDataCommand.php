<?php

namespace App\Console\Commands;

use App\Services\MasterData\MasterDataSyncService;
use Illuminate\Console\Command;

class SyncMasterDataCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'masterdata:sync
                            {--no-purge : Jangan hapus data sampel lokal sebelum sinkronisasi}
                            {--skip-members : Lewati pengambilan anggota kelas dari /kelas/{id}/siswa}';

    /**
     * @var string
     */
    protected $description = 'Tarik dan sinkronkan seluruh Master Data resmi (unit, tahun ajaran, guru, kelas, mapel, siswa, ekskul, pengguna) dari REST API MDM.';

    public function handle(MasterDataSyncService $syncService): int
    {
        $this->info('Memulai sinkronisasi penuh dengan REST API Master Data MDM...');

        $result = $syncService->syncAll(
            purgeSamples: ! (bool) $this->option('no-purge'),
            includeClassroomMembers: ! (bool) $this->option('skip-members'),
        );

        $this->line('Endpoint    : ' . ($result['endpoint'] ?? '-'));
        $this->line('HTTP Status : ' . ($result['http_status'] ?? '-'));
        $this->line('Status      : ' . ($result['ok'] ? 'BERHASIL' : 'GAGAL'));
        $this->line('Pesan       : ' . ($result['message'] ?? '-'));

        if (! empty($result['breakdown'])) {
            $this->newLine();
            $this->table(
                ['Entitas', 'Hasil'],
                collect($result['breakdown'])
                    ->map(fn ($value, $key): array => [
                        (string) $key,
                        is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value,
                    ])
                    ->values()
                    ->all()
            );
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
