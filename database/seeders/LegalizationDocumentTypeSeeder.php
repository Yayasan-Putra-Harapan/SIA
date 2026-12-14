<?php

namespace Database\Seeders;

use App\Models\LegalizationDocumentType;
use Illuminate\Database\Seeder;

class LegalizationDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code' => 'IJAZAH',
                'name' => 'Ijazah Kelulusan',
                'description' => 'Legalisasi salinan ijazah resmi kelulusan.',
                'requires_supporting_file' => true,
                'supporting_file_note' => 'Unggah pindaian/scan ijazah asli (PDF/JPG/PNG, maks. 5 MB).',
                'max_copies' => 10,
                'is_active' => true,
            ],
            [
                'code' => 'TRANSKRIP',
                'name' => 'Transkrip / Daftar Nilai',
                'description' => 'Legalisasi transkrip atau daftar nilai kelulusan/rapor akhir.',
                'requires_supporting_file' => true,
                'supporting_file_note' => 'Unggah scan halaman nilai/SKHU/transkrip asli (PDF/JPG/PNG, maks. 5 MB).',
                'max_copies' => 10,
                'is_active' => true,
            ],
            [
                'code' => 'SKL',
                'name' => 'Surat Keterangan Lulus',
                'description' => 'Legalisasi atau penerbitan salinan Surat Keterangan Lulus.',
                'requires_supporting_file' => false,
                'supporting_file_note' => 'Opsional: unggah surat keterangan sementara atau kartu identitas jika tersedia.',
                'max_copies' => 5,
                'is_active' => true,
            ],
            [
                'code' => 'LAINNYA',
                'name' => 'Dokumen Pendidikan Lainnya',
                'description' => 'Dokumen akademik atau sertifikat pendukung kelulusan lainnya.',
                'requires_supporting_file' => true,
                'supporting_file_note' => 'Unggah scan dokumen yang akan dilegalisasi.',
                'max_copies' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($types as $type) {
            LegalizationDocumentType::query()->updateOrCreate(
                ['code' => $type['code']],
                $type
            );
        }
    }
}
