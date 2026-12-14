<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Alumnus;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Role;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FoundationSampleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::query()->get()->keyBy('name');
        $smpUnit = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $smaUnit = EducationUnit::query()->where('code', 'SMA')->firstOrFail();

        $academicYearName = '2026/2027';
        $academicYearModel = AcademicYear::query()
            ->whereNull('education_unit_id')
            ->where('name', $academicYearName)
            ->first();

        // 1. Admin Yayasan (akses seluruh unit pendidikan)
        User::updateOrCreate(
            ['username' => 'admin.yayasan'],
            [
                'name' => 'Admin Yayasan Putra Harapan',
                'email' => 'admin.yayasan@putraharapan.sch.id',
                'email_verified_at' => now(),
                'password' => Hash::make(env('SEED_ADMIN_YAYASAN_PASSWORD', 'PutraHarapan!2026#AY')),
                'role_id' => $roles[UserRole::ADMIN_YAYASAN->value]->id,
                'education_unit_id' => null,
                'is_active' => true,
            ]
        );

        // 2. Admin Sekolah (khusus unit SMP)
        User::updateOrCreate(
            ['username' => 'admin.smp'],
            [
                'name' => 'Admin Sekolah SMP Putra Harapan',
                'email' => 'admin.smp@putraharapan.sch.id',
                'email_verified_at' => now(),
                'password' => Hash::make(env('SEED_ADMIN_SEKOLAH_PASSWORD', 'PutraHarapan!2026#AS')),
                'role_id' => $roles[UserRole::ADMIN_SEKOLAH->value]->id,
                'education_unit_id' => $smpUnit->id,
                'is_active' => true,
            ]
        );

        // 3. Guru (ditugaskan di SMP kelas VII-A mata pelajaran Matematika)
        $guruUser = User::updateOrCreate(
            ['username' => 'guru.putraharapan'],
            [
                'name' => 'Budi Santoso, S.Pd.',
                'email' => 'guru@putraharapan.sch.id',
                'email_verified_at' => now(),
                'password' => Hash::make(env('SEED_GURU_PASSWORD', 'PutraHarapan!2026#GR')),
                'role_id' => $roles[UserRole::GURU->value]->id,
                'education_unit_id' => $smpUnit->id,
                'is_active' => true,
            ]
        );

        $teacher = Teacher::updateOrCreate(
            ['user_id' => $guruUser->id],
            [
                'education_unit_id' => $smpUnit->id,
                'full_name' => $guruUser->name,
                'nip' => '198804152015031001',
                'gender' => 'L',
                'email' => $guruUser->email,
                'is_active' => true,
            ]
        );

        $classroomSmp7A = Classroom::updateOrCreate(
            [
                'education_unit_id' => $smpUnit->id,
                'name' => 'VII-A',
                'academic_year' => $academicYearName,
            ],
            [
                'grade_level' => 'VII',
                'academic_year_id' => $academicYearModel?->id,
                'homeroom_teacher_id' => $teacher->id,
                'is_active' => true,
            ]
        );

        Classroom::updateOrCreate(
            [
                'education_unit_id' => $smpUnit->id,
                'name' => 'VIII-B',
                'academic_year' => $academicYearName,
            ],
            [
                'grade_level' => 'VIII',
                'academic_year_id' => $academicYearModel?->id,
                'is_active' => true,
            ]
        );

        $subjectMath = Subject::updateOrCreate(
            [
                'education_unit_id' => $smpUnit->id,
                'code' => 'SMP-MTK',
            ],
            [
                'name' => 'Matematika',
                'default_kkm' => 75.00,
                'is_active' => true,
            ]
        );

        if ($academicYearModel !== null) {
            SubjectKkm::firstOrCreate(
                [
                    'subject_id' => $subjectMath->id,
                    'academic_year_id' => $academicYearModel->id,
                ],
                [
                    'education_unit_id' => $smpUnit->id,
                    'kkm' => 75.00,
                    'notes' => 'KKM awal tahun ajaran 2026/2027',
                ]
            );
        }

        TeacherAssignment::updateOrCreate(
            [
                'teacher_id' => $teacher->id,
                'classroom_id' => $classroomSmp7A->id,
                'subject_id' => $subjectMath->id,
            ],
            ['is_homeroom' => true]
        );

        // 4. Siswa (SMP kelas VII-A)
        $siswaUser = User::updateOrCreate(
            ['username' => 'siswa.putraharapan'],
            [
                'name' => 'Aisyah Putri Rahmawati',
                'email' => 'siswa@putraharapan.sch.id',
                'email_verified_at' => now(),
                'password' => Hash::make(env('SEED_SISWA_PASSWORD', 'PutraHarapan!2026#SW')),
                'role_id' => $roles[UserRole::SISWA->value]->id,
                'education_unit_id' => $smpUnit->id,
                'is_active' => true,
            ]
        );

        Student::updateOrCreate(
            ['user_id' => $siswaUser->id],
            [
                'education_unit_id' => $smpUnit->id,
                'classroom_id' => $classroomSmp7A->id,
                'entry_academic_year_id' => $academicYearModel?->id,
                'full_name' => $siswaUser->name,
                'nis' => '202607001',
                'nisn' => '0123456789',
                'gender' => 'P',
                'email' => $siswaUser->email,
                'status' => 'aktif',
                'enrolled_at' => '2026-07-13',
            ]
        );

        // 5. Alumni (lulusan SMA)
        $alumniUser = User::updateOrCreate(
            ['username' => 'alumni.putraharapan'],
            [
                'name' => 'Dimas Pratama Wijaya',
                'email' => 'alumni@putraharapan.sch.id',
                'email_verified_at' => now(),
                'password' => Hash::make(env('SEED_ALUMNI_PASSWORD', 'PutraHarapan!2026#AL')),
                'role_id' => $roles[UserRole::ALUMNI->value]->id,
                'education_unit_id' => $smaUnit->id,
                'is_active' => true,
            ]
        );

        Alumnus::updateOrCreate(
            ['user_id' => $alumniUser->id],
            [
                'education_unit_id' => $smaUnit->id,
                'graduation_year' => '2024',
                'phone' => '081234567890',
                'current_activity' => 'Mahasiswa S1 Teknik Informatika',
                'address' => 'Purwokerto, Banyumas',
            ]
        );
    }
}
