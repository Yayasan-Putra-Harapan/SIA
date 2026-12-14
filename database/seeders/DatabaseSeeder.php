<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AcademicYearSeeder::class,
            LegalizationDocumentTypeSeeder::class,
            AhpSetupSeeder::class,
            RiskNormalizationConfigSeeder::class,
            FoundationSampleSeeder::class,
            ReportCardSeeder::class,
        ]);
    }
}
