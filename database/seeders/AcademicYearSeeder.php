<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectKkm;
use Illuminate\Database\Seeder;

class AcademicYearSeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::withTrashed()
            ->whereNull('education_unit_id')
            ->where('name', '2026/2027')
            ->first();

        if ($academicYear === null) {
            $hasActiveGlobalYear = AcademicYear::query()
                ->whereNull('education_unit_id')
                ->where('is_active', true)
                ->exists();

            $academicYear = AcademicYear::create([
                'education_unit_id' => null,
                'name' => '2026/2027',
                'start_date' => '2026-07-13',
                'end_date' => '2027-06-25',
                'is_active' => ! $hasActiveGlobalYear,
            ]);
        } elseif ($academicYear->trashed()) {
            $academicYear->restore();
        }

        $hasActiveSemester = Semester::query()
            ->whereHas('academicYear', fn ($query) => $query->whereNull('education_unit_id'))
            ->where('is_active', true)
            ->exists();

        Semester::updateOrCreate(
            [
                'academic_year_id' => $academicYear->id,
                'type' => 'ganjil',
            ],
            [
                'name' => 'Semester Ganjil',
                'start_date' => '2026-07-13',
                'end_date' => '2026-12-18',
                'is_active' => ! $hasActiveSemester ? true : Semester::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('type', 'ganjil')
                    ->value('is_active') ?? false,
            ]
        );

        Semester::updateOrCreate(
            [
                'academic_year_id' => $academicYear->id,
                'type' => 'genap',
            ],
            [
                'name' => 'Semester Genap',
                'start_date' => '2027-01-04',
                'end_date' => '2027-06-25',
                'is_active' => Semester::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('type', 'genap')
                    ->value('is_active') ?? false,
            ]
        );

        // Hubungkan kelas eksisting pada tahun 2026/2027 yang belum memiliki academic_year_id
        Classroom::query()
            ->whereNull('academic_year_id')
            ->where('academic_year', '2026/2027')
            ->update(['academic_year_id' => $academicYear->id]);

        // Sinkronkan riwayat KKM awal untuk mata pelajaran eksisting bila belum tercatat
        Subject::query()->each(function (Subject $subject) use ($academicYear): void {
            SubjectKkm::firstOrCreate(
                [
                    'subject_id' => $subject->id,
                    'academic_year_id' => $academicYear->id,
                ],
                [
                    'education_unit_id' => $subject->education_unit_id,
                    'kkm' => $subject->default_kkm ?? 75.00,
                    'notes' => 'KKM awal tahun ajaran 2026/2027',
                ]
            );
        });
    }
}
