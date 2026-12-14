<?php

namespace Database\Seeders;

use App\Models\EducationUnit;
use Illuminate\Database\Seeder;

class EducationUnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            [
                'code' => 'KB',
                'name' => 'Kelompok Bermain (KB) Putra Harapan',
                'level' => 'kb',
                'has_risk_analysis' => false,
            ],
            [
                'code' => 'TK',
                'name' => 'Taman Kanak-Kanak (TK) Putra Harapan',
                'level' => 'tk',
                'has_risk_analysis' => false,
            ],
            [
                'code' => 'SD',
                'name' => 'Sekolah Dasar (SD) Putra Harapan',
                'level' => 'sd',
                'has_risk_analysis' => true,
            ],
            [
                'code' => 'SMP',
                'name' => 'Sekolah Menengah Pertama (SMP) Putra Harapan',
                'level' => 'smp',
                'has_risk_analysis' => true,
            ],
            [
                'code' => 'SMA',
                'name' => 'Sekolah Menengah Atas (SMA) Putra Harapan',
                'level' => 'sma',
                'has_risk_analysis' => true,
            ],
            [
                'code' => 'BOARDING',
                'name' => 'Boarding School Putra Harapan',
                'level' => 'boarding',
                'has_risk_analysis' => false,
            ],
        ];

        foreach ($units as $unit) {
            EducationUnit::updateOrCreate(
                ['code' => $unit['code']],
                [
                    'name' => $unit['name'],
                    'level' => $unit['level'],
                    'has_risk_analysis' => $unit['has_risk_analysis'],
                    'is_active' => true,
                ]
            );
        }
    }
}
