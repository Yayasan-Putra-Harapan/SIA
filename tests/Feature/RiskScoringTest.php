<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\AhpAssessment;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\AhpCalculationService;
use App\Services\RiskScoringService;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\AhpSetupSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RiskNormalizationConfigSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskScoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AcademicYearSeeder::class,
            AhpSetupSeeder::class,
            RiskNormalizationConfigSeeder::class,
        ]);
    }

    public function test_category_classification_intervals_and_normalization_math(): void
    {
        $this->assertSame('rendah', RiskScoringService::classifyRisk(0.0));
        $this->assertSame('rendah', RiskScoringService::classifyRisk(0.3333));
        $this->assertSame('rendah', RiskScoringService::classifyRisk(0.33334));
        $this->assertSame('sedang', RiskScoringService::classifyRisk(0.3334));
        $this->assertSame('sedang', RiskScoringService::classifyRisk(0.6667));
        $this->assertSame('sedang', RiskScoringService::classifyRisk(0.66674));
        $this->assertSame('tinggi', RiskScoringService::classifyRisk(0.6668));
        $this->assertSame('tinggi', RiskScoringService::classifyRisk(1.0));

        // Zero-divisor safety & clamping to [0, 1]
        $this->assertSame(0.0, RiskScoringService::normalizeInverse(80, 100, 100));
        $this->assertSame(0.0, RiskScoringService::normalizePositive(10, 20, 20));
        $this->assertSame(1.0, RiskScoringService::normalizePositive(35, 0, 20));
        $this->assertSame(0.30, RiskScoringService::normalizeInverse(70, 0, 100));
    }

    public function test_blocks_execution_when_ahp_not_finalized_and_rejects_inconsistent_ahp_adoption(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        // Attempt to run analysis before AHP final weights are adopted => fails gracefully with error flash
        $this->actingAs($adminYayasan)
            ->post(route('risk.analyze.execute'), [
                'scope_type' => 'unit',
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'education_unit_id' => $smp->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Store an inconsistent AHP matrix (CR > 0.10)
        $evalSmp = AhpEvaluator::query()->where('code', 'KEPSEK_SMP')->firstOrFail();
        $this->actingAs($adminYayasan)->post(route('ahp.store', $evalSmp->id), [
            'assessment_date' => '2026-12-03',
            'is_test_data' => false,
            'comparisons' => [
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 9],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'right', 'saaty_scale' => 9],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 9],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ],
        ])->assertRedirect();

        $inconsistent = AhpAssessment::query()->where('ahp_evaluator_id', $evalSmp->id)->firstOrFail();
        $this->assertFalse($inconsistent->is_consistent);

        // Adopting an inconsistent AHP matrix must be rejected by FormRequest validation
        $this->actingAs($adminYayasan)
            ->post(route('risk.config.adopt-ahp'), [
                'combination_method' => 'single_evaluator',
                'assessment_ids' => [$inconsistent->id],
                'methodology_notes' => 'Mencoba adopsi matriks tidak konsisten',
            ])
            ->assertSessionHasErrors('assessment_ids');
    }

    public function test_manual_verified_risk_scoring_incomplete_data_and_reanalysis_history(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();
        $genap = Semester::query()->where('academic_year_id', $year->id)->where('type', 'genap')->firstOrFail();

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        // Adopt valid consistent AHP configuration with exact known weights [0.40, 0.30, 0.20, 0.10]
        $evalSmp = AhpEvaluator::query()->where('code', 'KEPSEK_SMP')->firstOrFail();
        $service = app(AhpCalculationService::class);
        $calc = $service->calculateFromMatrix([
            [1, 1, 1, 1],
            [1, 1, 1, 1],
            [1, 1, 1, 1],
            [1, 1, 1, 1],
        ]);
        $ahpAssess = AhpAssessment::create([
            'ahp_evaluator_id' => $evalSmp->id,
            'version_number' => 1,
            'assessment_date' => '2026-12-03',
            'is_test_data' => false,
            'is_current' => true,
            'lambda_max' => $calc['lambda_max'],
            'consistency_index' => $calc['consistency_index'],
            'random_index' => 0.90,
            'consistency_ratio' => $calc['consistency_ratio'],
            'is_consistent' => true,
            'matrix_snapshot' => $calc['matrix'],
            'column_sums_snapshot' => $calc['column_sums'],
            'normalized_snapshot' => $calc['normalized_matrix'],
            'weights_snapshot' => $calc['weights_by_code'],
            'created_by' => $adminYayasan->id,
        ]);

        AhpFinalConfiguration::create([
            'status' => 'adopted',
            'combination_method' => 'single_evaluator',
            'source_assessment_ids' => [$ahpAssess->id],
            'adopted_weights' => ['C1' => 0.40, 'C2' => 0.30, 'C3' => 0.20, 'C4' => 0.10],
            'methodology_notes' => 'Pengujian terukur dengan bobot 0.40, 0.30, 0.20, 0.10',
            'configured_by' => $adminYayasan->id,
            'configured_at' => now(),
        ]);

        $class = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VIII-A',
        ]);

        $sub1 = Subject::create(['education_unit_id' => $smp->id, 'code' => 'SMP-MTK', 'name' => 'Matematika', 'default_kkm' => 75]);
        $sub2 = Subject::create(['education_unit_id' => $smp->id, 'code' => 'SMP-IND', 'name' => 'Bahasa Indonesia', 'default_kkm' => 75]);

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create(['user_id' => $guruUser->id, 'education_unit_id' => $smp->id, 'full_name' => $guruUser->name]);
        TeacherAssignment::create(['teacher_id' => $teacher->id, 'classroom_id' => $class->id, 'subject_id' => $sub1->id]);
        TeacherAssignment::create(['teacher_id' => $teacher->id, 'classroom_id' => $class->id, 'subject_id' => $sub2->id]);

        // Student 1 (High Risk): Ganjil avg = 90, Genap avg = 70 (both below KKM 75 => 100%), Attendance = 50% (2/4 hadir)
        $highStudent = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $class->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '260001',
            'full_name' => 'Siswa Risiko Tinggi',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Student 2 (Low Risk): Ganjil avg = 80, Genap grades = [75, 85] (75 == KKM => passed, 0% below KKM; avg=80 => decline=0), Attendance 100%
        $lowStudent = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $class->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '260002',
            'full_name' => 'Siswa Risiko Rendah',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Student 3 (Incomplete Data): Missing Genap grades & attendance
        $incompleteStudent = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $class->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '260003',
            'full_name' => 'Siswa Data Kurang',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Grades for Ganjil & Genap
        foreach ([[$highStudent, 90, 70], [$lowStudent, 80, 75, 85]] as $setup) {
            $st = $setup[0];
            $ganjilScore = $setup[1];
            $genapScore1 = $setup[2];
            $genapScore2 = $setup[3] ?? $genapScore1;

            foreach ([$sub1, $sub2] as $idx => $sub) {
                Grade::create([
                    'student_id' => $st->id,
                    'education_unit_id' => $smp->id,
                    'classroom_id' => $class->id,
                    'subject_id' => $sub->id,
                    'academic_year_id' => $year->id,
                    'semester_id' => $ganjil->id,
                    'final_score' => $ganjilScore,
                    'kkm_snapshot' => 75,
                    'is_passed' => $ganjilScore >= 75,
                ]);

                $gScore = $idx === 0 ? $genapScore1 : $genapScore2;
                Grade::create([
                    'student_id' => $st->id,
                    'education_unit_id' => $smp->id,
                    'classroom_id' => $class->id,
                    'subject_id' => $sub->id,
                    'academic_year_id' => $year->id,
                    'semester_id' => $genap->id,
                    'final_score' => $gScore,
                    'kkm_snapshot' => 75,
                    'is_passed' => $gScore >= 75,
                ]);
            }
        }

        // Attendance for Genap: HighStudent (2 hadir, 2 alpa = 50%), LowStudent (2 hadir = 100%)
        foreach (['2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14'] as $i => $date) {
            $sess = AttendanceSession::create([
                'education_unit_id' => $smp->id,
                'classroom_id' => $class->id,
                'academic_year_id' => $year->id,
                'semester_id' => $genap->id,
                'attendance_date' => $date,
                'session_type' => 'harian',
            ]);
            Attendance::create([
                'attendance_session_id' => $sess->id,
                'student_id' => $highStudent->id,
                'education_unit_id' => $smp->id,
                'classroom_id' => $class->id,
                'academic_year_id' => $year->id,
                'semester_id' => $genap->id,
                'attendance_date' => $date,
                'session_type' => 'harian',
                'status' => $i < 2 ? AttendanceStatus::HADIR->value : AttendanceStatus::ALPA->value,
            ]);
            if ($i < 2) {
                Attendance::create([
                    'attendance_session_id' => $sess->id,
                    'student_id' => $lowStudent->id,
                    'education_unit_id' => $smp->id,
                    'classroom_id' => $class->id,
                    'academic_year_id' => $year->id,
                    'semester_id' => $genap->id,
                    'attendance_date' => $date,
                    'session_type' => 'harian',
                    'status' => AttendanceStatus::HADIR->value,
                ]);
            }
        }

        // Run classroom analysis for Genap
        $this->actingAs($adminYayasan)
            ->post(route('risk.analyze.execute'), [
                'scope_type' => 'classroom',
                'academic_year_id' => $year->id,
                'semester_id' => $genap->id,
                'classroom_id' => $class->id,
                'is_test_data' => true,
            ])
            ->assertRedirect();

        // Manual check HighStudent:
        // N1=(100-70)/100=0.30, N2=(20-0)/20=1.0, N3=(100-0)/100=1.0, N4=(100-50)/100=0.50
        // Score = 0.40*0.30 + 0.30*1.0 + 0.20*1.0 + 0.10*0.50 = 0.67 => tinggi
        $highAssess = StudentRiskAssessment::query()->where('student_id', $highStudent->id)->where('is_current', true)->firstOrFail();
        $this->assertSame('completed', $highAssess->analysis_status);
        $this->assertEqualsWithDelta(70.0, $highAssess->c1_value, 1e-4);
        $this->assertEqualsWithDelta(20.0, $highAssess->c2_value, 1e-4);
        $this->assertEqualsWithDelta(100.0, $highAssess->c3_value, 1e-4);
        $this->assertEqualsWithDelta(50.0, $highAssess->c4_value, 1e-4);
        $this->assertEqualsWithDelta(0.67, $highAssess->risk_score, 1e-6);
        $this->assertSame('tinggi', $highAssess->risk_category);

        // Manual check LowStudent:
        // N1=(100-80)/100=0.20, N2=0, N3=0, N4=0 => Score = 0.40*0.20 = 0.08 => rendah
        $lowAssess = StudentRiskAssessment::query()->where('student_id', $lowStudent->id)->where('is_current', true)->firstOrFail();
        $this->assertSame('completed', $lowAssess->analysis_status);
        $this->assertEqualsWithDelta(0.0, $lowAssess->c3_value, 1e-4); // 75 == KKM is passed
        $this->assertEqualsWithDelta(0.08, $lowAssess->risk_score, 1e-6);
        $this->assertSame('rendah', $lowAssess->risk_category);

        // Incomplete student must NOT receive a fake score
        $incAssess = StudentRiskAssessment::query()->where('student_id', $incompleteStudent->id)->where('is_current', true)->firstOrFail();
        $this->assertSame('data_incomplete', $incAssess->analysis_status);
        $this->assertNull($incAssess->risk_score);
        $this->assertContains('C1', $incAssess->missing_criteria);
        $this->assertContains('C2', $incAssess->missing_criteria);
        $this->assertContains('C3', $incAssess->missing_criteria);
        $this->assertContains('C4', $incAssess->missing_criteria);

        // Re-running single student creates version 2 while keeping version 1 intact
        $this->actingAs($adminYayasan)
            ->post(route('risk.analyze.execute'), [
                'scope_type' => 'student',
                'academic_year_id' => $year->id,
                'semester_id' => $genap->id,
                'student_id' => $highStudent->id,
                'is_test_data' => true,
            ])
            ->assertRedirect();

        $this->assertSame(2, StudentRiskAssessment::query()->where('student_id', $highStudent->id)->count());
        $this->assertFalse($highAssess->fresh()->is_current);
        $v2 = StudentRiskAssessment::query()->where('student_id', $highStudent->id)->where('version_number', 2)->firstOrFail();
        $this->assertTrue($v2->is_current);
        $this->assertEqualsWithDelta(0.67, $v2->risk_score, 1e-6);
    }

    public function test_level_restriction_and_five_role_rbac(): void
    {
        $tk = EducationUnit::query()->where('code', 'TK')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $adminTk = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $tk)->create();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $guruSmp = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $siswa = User::factory()->withRole(UserRole::SISWA, $sma)->create();
        $alumni = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();

        // Non-eligible unit (TK) is forbidden from Risk Scoring endpoints
        $this->actingAs($adminTk)->get(route('risk.dashboard'))->assertForbidden();
        $this->actingAs($adminYayasan)->post(route('risk.analyze.execute'), [
            'scope_type' => 'unit',
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'education_unit_id' => $tk->id,
        ])->assertForbidden();

        // Admin Sekolah SMP can view dashboard & run form, but forbidden from global config & SMA execution
        $this->actingAs($adminSmp)->get(route('risk.dashboard'))->assertOk();
        $this->actingAs($adminSmp)->get(route('risk.analyze.form'))->assertOk();
        $this->actingAs($adminSmp)->get(route('risk.config.index'))->assertForbidden();
        $this->actingAs($adminSmp)->post(route('risk.analyze.execute'), [
            'scope_type' => 'unit',
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'education_unit_id' => $sma->id,
        ])->assertForbidden();

        // Guru dengan kelas ampuan SMP boleh mengakses dashboard & menjalankan analisis KHUSUS kelas ampuannya saja
        $teacherSmp = \App\Models\Teacher::create([
            'user_id' => $guruSmp->id,
            'education_unit_id' => $smp->id,
            'full_name' => $guruSmp->name,
            'status' => 'aktif',
        ]);
        $assignedClass = \App\Models\Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'VII-Ampuan',
            'academic_year' => $year->name,
        ]);
        $unassignedClass = \App\Models\Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'VII-Lain',
            'academic_year' => $year->name,
        ]);
        $subSmp = \App\Models\Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-GURU-TST',
            'name' => 'IPA Terpadu',
            'default_kkm' => 75,
        ]);
        \App\Models\TeacherAssignment::create([
            'teacher_id' => $teacherSmp->id,
            'classroom_id' => $assignedClass->id,
            'subject_id' => $subSmp->id,
            'academic_year_id' => $year->id,
        ]);

        $this->actingAs($guruSmp)->get(route('risk.dashboard'))->assertOk();
        $this->actingAs($guruSmp)->get(route('guru.risk-analysis'))->assertOk();
        $this->actingAs($guruSmp)->get(route('risk.analyze.form'))->assertOk();
        $this->actingAs($guruSmp)->get(route('risk.config.index'))->assertForbidden();

        // Guru dilarang menganalisis seluruh unit, foundation, atau kelas yang bukan ampuannya
        $this->actingAs($guruSmp)->post(route('risk.analyze.execute'), [
            'scope_type' => 'unit',
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'education_unit_id' => $smp->id,
        ])->assertForbidden();
        $this->actingAs($guruSmp)->post(route('risk.analyze.execute'), [
            'scope_type' => 'foundation',
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
        ])->assertForbidden();
        $this->actingAs($guruSmp)->post(route('risk.analyze.execute'), [
            'scope_type' => 'classroom',
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $unassignedClass->id,
        ])->assertForbidden();

        // Siswa & Alumni strictly forbidden from all Risk Scoring endpoints
        foreach ([$siswa, $alumni] as $blocked) {
            $this->actingAs($blocked)->get(route('risk.dashboard'))->assertForbidden();
            $this->actingAs($blocked)->get(route('risk.students'))->assertForbidden();
            $this->actingAs($blocked)->get(route('risk.history'))->assertForbidden();
        }
    }
}
