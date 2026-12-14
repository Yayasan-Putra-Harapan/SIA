<?php

namespace Database\Seeders;

use App\Models\AhpCriterion;
use App\Models\AhpEvaluator;
use App\Models\EducationUnit;
use Illuminate\Database\Seeder;

class AhpSetupSeeder extends Seeder
{
    /**
     * Inisialisasi empat kriteria baku dan tiga evaluator wawancara AHP
     * tanpa mengisi nilai perbandingan atau bobot buatan.
     */
    public function run(): void
    {
        $criteria = [
            [
                'code' => 'C1',
                'name' => 'Rata-rata Nilai Akademik',
                'description' => 'Menggambarkan rata-rata nilai akademik siswa. Nilai rata-rata yang lebih rendah menunjukkan risiko lebih tinggi.',
                'risk_direction' => 'lower_is_riskier',
                'sort_order' => 1,
            ],
            [
                'code' => 'C2',
                'name' => 'Penurunan Rata-rata Nilai',
                'description' => 'Menggambarkan penurunan rata-rata nilai antara semester sebelumnya dan semester berjalan. Penurunan lebih besar menunjukkan risiko lebih tinggi.',
                'risk_direction' => 'higher_is_riskier',
                'sort_order' => 2,
            ],
            [
                'code' => 'C3',
                'name' => 'Persentase Mata Pelajaran di Bawah KKM',
                'description' => 'Menggambarkan persentase mata pelajaran dengan nilai di bawah KKM. Persentase lebih tinggi menunjukkan risiko lebih tinggi.',
                'risk_direction' => 'higher_is_riskier',
                'sort_order' => 3,
            ],
            [
                'code' => 'C4',
                'name' => 'Persentase Kehadiran',
                'description' => 'Menggambarkan tingkat kehadiran siswa. Persentase kehadiran lebih rendah menunjukkan risiko lebih tinggi.',
                'risk_direction' => 'lower_is_riskier',
                'sort_order' => 4,
            ],
        ];

        foreach ($criteria as $criterion) {
            AhpCriterion::query()->updateOrCreate(
                ['code' => $criterion['code']],
                $criterion
            );
        }

        $sdUnit = EducationUnit::query()->where('level', 'sd')->first();
        $smpUnit = EducationUnit::query()->where('level', 'smp')->first();
        $smaUnit = EducationUnit::query()->where('level', 'sma')->first();

        $evaluators = [
            [
                'code' => 'KEPSEK_SD',
                'title' => 'Kepala Sekolah SD',
                'school_level' => 'sd',
                'education_unit_id' => $sdUnit?->id,
                'is_active' => true,
            ],
            [
                'code' => 'KEPSEK_SMP',
                'title' => 'Kepala Sekolah SMP',
                'school_level' => 'smp',
                'education_unit_id' => $smpUnit?->id,
                'is_active' => true,
            ],
            [
                'code' => 'KEPSEK_SMA',
                'title' => 'Kepala Sekolah SMA',
                'school_level' => 'sma',
                'education_unit_id' => $smaUnit?->id,
                'is_active' => true,
            ],
        ];

        foreach ($evaluators as $evaluator) {
            AhpEvaluator::query()->updateOrCreate(
                ['code' => $evaluator['code']],
                $evaluator
            );
        }
    }
}
