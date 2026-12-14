<?php

namespace Tests\Feature;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\GradeScale;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\AcademicGradeService;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GradeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AcademicYearSeeder::class,
        ]);
    }

    public function test_guru_can_input_edit_and_view_assigned_grades_only_and_prevents_duplicates(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $classA = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-A',
        ]);
        $classB = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-B',
        ]);

        $math = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-MTK',
            'name' => 'Matematika',
            'default_kkm' => 75,
        ]);
        $ipa = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-IPA',
            'name' => 'IPA',
            'default_kkm' => 78,
        ]);

        SubjectKkm::create([
            'subject_id' => $math->id,
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'kkm' => 80.00,
        ]);

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create([
            'user_id' => $guruUser->id,
            'education_unit_id' => $smp->id,
            'full_name' => $guruUser->name,
        ]);
        TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'classroom_id' => $classA->id,
            'subject_id' => $math->id,
        ]);

        $studentA = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'nis' => '20260701',
            'full_name' => 'Siswa A',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $studentB = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classB->id,
            'nis' => '20260702',
            'full_name' => 'Siswa B',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // 1. Guru dapat membuka input nilai untuk kelas VII-A & Matematika
        $this->actingAs($guruUser)->get(route('grades.input', [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classA->id,
            'subject_id' => $math->id,
        ]))->assertOk();

        // 2. Guru dapat menyimpan nilai (menggunakan KKM periode = 80.00; 79.50 -> Belum Tuntas)
        $this->actingAs($guruUser)
            ->post(route('grades.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classA->id,
                'subject_id' => $math->id,
                'grades' => [
                    ['student_id' => $studentA->id, 'final_score' => 79.5],
                ],
            ])
            ->assertRedirect();

        $grade = Grade::query()->where('student_id', $studentA->id)->firstOrFail();
        $this->assertEquals(79.5, $grade->final_score);
        $this->assertEquals(80.0, $grade->kkm_snapshot);
        $this->assertFalse($grade->is_passed);

        // 3. Simpan ulang nilai yang diperbarui -> tidak membuat baris duplikat & mencatat riwayat
        $this->actingAs($guruUser)
            ->post(route('grades.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classA->id,
                'subject_id' => $math->id,
                'reason' => 'Perbaikan nilai remedial',
                'grades' => [
                    ['student_id' => $studentA->id, 'final_score' => 84.25],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(1, Grade::query()->where('student_id', $studentA->id)->count());
        $grade->refresh();
        $this->assertEquals(84.25, $grade->final_score);
        $this->assertTrue($grade->is_passed);
        $this->assertSame(2, GradeHistory::query()->where('grade_id', $grade->id)->count());

        // 4. Perubahan KKM tahun ajaran berikutnya tidak mengubah kkm_snapshot historis
        $nextYear = AcademicYear::create(['name' => '2027/2028']);
        SubjectKkm::create([
            'subject_id' => $math->id,
            'education_unit_id' => $smp->id,
            'academic_year_id' => $nextYear->id,
            'kkm' => 90.00,
        ]);
        $this->assertEquals(80.0, $grade->fresh()->kkm_snapshot);
        $this->assertTrue($grade->fresh()->is_passed);

        // 5. Guru ditolak (403) menginput nilai di luar penugasannya (mapel IPA atau kelas VII-B)
        $this->actingAs($guruUser)->post(route('grades.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classA->id,
            'subject_id' => $ipa->id,
            'grades' => [['student_id' => $studentA->id, 'final_score' => 85]],
        ])->assertForbidden();

        $this->actingAs($guruUser)->post(route('grades.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classB->id,
            'subject_id' => $math->id,
            'grades' => [['student_id' => $studentB->id, 'final_score' => 85]],
        ])->assertForbidden();
    }

    public function test_grade_scale_validation_and_role_access_boundaries(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $alumniUser = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();

        $smpClass = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VIII-A',
        ]);
        $smaClass = Classroom::create([
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'XI-A',
        ]);
        $smpSubj = Subject::create(['education_unit_id' => $smp->id, 'code' => 'SMP-BIN', 'name' => 'Bahasa Indonesia', 'default_kkm' => 75]);
        $smaSubj = Subject::create(['education_unit_id' => $sma->id, 'code' => 'SMA-FIS', 'name' => 'Fisika', 'default_kkm' => 75]);

        $studentSmp = Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $smpClass->id,
            'nis' => '20260801',
            'full_name' => 'Siswa SMP',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $studentSma = Student::create([
            'education_unit_id' => $sma->id,
            'classroom_id' => $smaClass->id,
            'nis' => '20261101',
            'full_name' => 'Siswa SMA',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Konfigurasi skala SMP: 10..100
        GradeScale::create(['education_unit_id' => $smp->id, 'min_score' => 10, 'max_score' => 100]);

        // Nilai di bawah min (5) dan di atas max (105) ditolak
        $this->actingAs($adminSmp)->post(route('grades.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $smpClass->id,
            'subject_id' => $smpSubj->id,
            'grades' => [['student_id' => $studentSmp->id, 'final_score' => 5]],
        ])->assertSessionHasErrors('grades.0.final_score');

        $this->actingAs($adminSmp)->post(route('grades.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $smpClass->id,
            'subject_id' => $smpSubj->id,
            'grades' => [['student_id' => $studentSmp->id, 'final_score' => 105]],
        ])->assertSessionHasErrors('grades.0.final_score');

        // Simpan nilai valid SMP & SMA
        $this->actingAs($adminSmp)->post(route('grades.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $smpClass->id,
            'subject_id' => $smpSubj->id,
            'grades' => [['student_id' => $studentSmp->id, 'final_score' => 88]],
        ])->assertRedirect();

        $gradeSma = Grade::create([
            'student_id' => $studentSma->id,
            'education_unit_id' => $sma->id,
            'classroom_id' => $smaClass->id,
            'subject_id' => $smaSubj->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'final_score' => 91,
            'kkm_snapshot' => 75,
            'is_passed' => true,
        ]);

        // Admin Yayasan dapat memantau seluruh unit
        $this->actingAs($adminYayasan)->get(route('grades.index'))->assertOk();
        $this->actingAs($adminYayasan)->get(route('grades.show', $gradeSma))->assertOk();

        // Admin SMP ditolak melihat/mengubah nilai SMA
        $this->actingAs($adminSmp)->get(route('grades.show', $gradeSma))->assertForbidden();

        // Siswa hanya melihat nilainya lewat /siswa/nilai, ditolak di /nilai/*
        $this->actingAs($siswaUser)->get(route('siswa.grades'))->assertOk();
        $this->actingAs($siswaUser)->get(route('grades.index'))->assertForbidden();

        // Alumni ditolak di semua rute nilai
        $this->actingAs($alumniUser)->get(route('grades.index'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('siswa.grades'))->assertForbidden();
    }

    public function test_controlled_semester_average_decline_incomplete_data_and_historical_persistence(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();
        $genap = Semester::query()->where('academic_year_id', $year->id)->where('type', 'genap')->firstOrFail();

        $class7A = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-A',
        ]);
        $class8A = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VIII-A',
        ]);

        $subj1 = Subject::create(['education_unit_id' => $smp->id, 'code' => 'M1', 'name' => 'Matematika', 'default_kkm' => 75]);
        $subj2 = Subject::create(['education_unit_id' => $smp->id, 'code' => 'M2', 'name' => 'IPA', 'default_kkm' => 75]);
        $subj3 = Subject::create(['education_unit_id' => $smp->id, 'code' => 'M3', 'name' => 'Bahasa Inggris', 'default_kkm' => 75]);

        $student = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $class7A->id,
            'nis' => '20260999',
            'full_name' => 'Siswa Uji Perhitungan',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);

        /** @var AcademicGradeService $service */
        $service = app(AcademicGradeService::class);

        // Skenario 1: Data belum lengkap (baru 2 dari 3 mapel di Semester Ganjil: 80 dan 90 -> rata-rata = 85.00, bukan (80+90+0)/3)
        Grade::create([
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $class7A->id,
            'subject_id' => $subj1->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'final_score' => 80.00,
            'kkm_snapshot' => 75.00,
            'is_passed' => true,
        ]);
        Grade::create([
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $class7A->id,
            'subject_id' => $subj2->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'final_score' => 90.00,
            'kkm_snapshot' => 75.00,
            'is_passed' => true,
        ]);

        $incompleteSummary = $service->calculateStudentSemesterSummary($student, $year->id, $ganjil->id);
        $this->assertEquals(85.00, $incompleteSummary['average_score']);
        $this->assertFalse($incompleteSummary['is_complete']);
        $this->assertSame('incomplete', $incompleteSummary['completeness_status']);

        // Perbandingan ketika semester ganjil belum lengkap harus 'incomplete', bukan 0
        $incompleteComp = $service->compareStudentSemesters($student, $year->id, $genap->id, $year->id, $ganjil->id);
        $this->assertFalse($incompleteComp['is_comparable']);
        $this->assertSame('incomplete', $incompleteComp['data_status']);
        $this->assertNull($incompleteComp['decline_amount']);

        // Skenario 2: Lengkapi Semester Ganjil (80, 90, 85 -> rata-rata = 255 / 3 = 85.00)
        Grade::create([
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $class7A->id,
            'subject_id' => $subj3->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'final_score' => 85.00,
            'kkm_snapshot' => 75.00,
            'is_passed' => true,
        ]);

        // Isi lengkap Semester Genap (78, 82, 74 -> rata-rata = 234 / 3 = 78.00)
        // Penurunan manual = 85.00 - 78.00 = 7.00 poin
        foreach ([[$subj1->id, 78.00], [$subj2->id, 82.00], [$subj3->id, 74.00]] as [$subjId, $score]) {
            Grade::create([
                'student_id' => $student->id,
                'education_unit_id' => $smp->id,
                'classroom_id' => $class7A->id,
                'subject_id' => $subjId,
                'academic_year_id' => $year->id,
                'semester_id' => $genap->id,
                'final_score' => $score,
                'kkm_snapshot' => 75.00,
                'is_passed' => $score >= 75.00,
            ]);
        }

        $compDecline = $service->compareStudentSemesters($student, $year->id, $genap->id, $year->id, $ganjil->id);
        $this->assertTrue($compDecline['is_comparable']);
        $this->assertEquals(85.00, $compDecline['previous']['average_score']);
        $this->assertEquals(78.00, $compDecline['current']['average_score']);
        $this->assertEquals(7.00, $compDecline['decline_amount']);
        $this->assertEquals(-7.00, $compDecline['delta']);
        $this->assertTrue($compDecline['risk_analysis_eligible']);

        // Skenario 3: Jika semester berjalan lebih tinggi (membandingkan Ganjil 85.00 vs Genap 78.00 -> naik +7.00 -> decline = 0.00)
        $compNoDecline = $service->compareStudentSemesters($student, $year->id, $ganjil->id, $year->id, $genap->id);
        $this->assertTrue($compNoDecline['is_comparable']);
        $this->assertEquals(0.00, $compNoDecline['decline_amount']);
        $this->assertEquals(7.00, $compNoDecline['delta']);

        // Skenario 4: Riwayat nilai tetap terhubung ke kelas VII-A meskipun siswa pindah ke kelas VIII-A & status Lulus
        $student->update(['classroom_id' => $class8A->id, 'status' => StudentStatus::LULUS->value]);
        $historical = Grade::query()->where('student_id', $student->id)->where('semester_id', $ganjil->id)->firstOrFail();
        $this->assertSame($class7A->id, $historical->classroom_id);
    }
}
