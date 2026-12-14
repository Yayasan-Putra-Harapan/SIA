<?php

namespace Database\Seeders;

use App\Models\RiskNormalizationConfig;
use Illuminate\Database\Seeder;

class RiskNormalizationConfigSeeder extends Seeder
{
    public function run(): void
    {
        if (RiskNormalizationConfig::query()->exists()) {
            return;
        }

        RiskNormalizationConfig::create([
            'version_number' => 1,
            'c1_min' => 0.0000,
            'c1_max' => 100.0000,
            'c2_min' => 0.0000,
            'c2_max' => 20.0000,
            'c2_is_research_approved' => false,
            'c3_min' => 0.0000,
            'c3_max' => 100.0000,
            'c3_is_research_approved' => false,
            'c4_min' => 0.0000,
            'c4_max' => 100.0000,
            'documentation_notes' => 'Konfigurasi awal: C1 & C4 memakai skala baku 0-100; rentang C2 (maks 20 poin penurunan) dan C3 (0-100% mapel di bawah KKM) perlu dikonfirmasi dan disahkan sesuai dokumen metodologi penelitian.',
            'is_active' => true,
        ]);
    }
}
