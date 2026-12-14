<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LegalizationStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Alumnus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\LegalizationDocumentType;
use App\Models\LegalizationRequest;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\CorePlatformIntegrationService;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\AhpSetupSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\LegalizationDocumentTypeSeeder;
use Database\Seeders\RiskNormalizationConfigSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AcademicYearSeeder::class,
            LegalizationDocumentTypeSeeder::class,
            AhpSetupSeeder::class,
            RiskNormalizationConfigSeeder::class,
        ]);
    }

    public function test_admin_yayasan_dashboard_integrates_real_counts_filters_and_core_platform_status(): void
    {
        $sd = EducationUnit::query()->where('code', 'SD')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $sdClass = Classroom::create(['education_unit_id' => $sd->id, 'academic_year_id' => $year->id, 'academic_year' => $year->name, 'name' => 'IV-A']);
        $smpClass = Classroom::create(['education_unit_id' => $smp->id, 'academic_year_id' => $year->id, 'academic_year' => $year->name, 'name' => 'VII-A']);

        Student::create(['education_unit_id' => $sd->id, 'classroom_id' => $sdClass->id, 'nis' => '1001', 'full_name' => 'Siswa SD', 'status' => StudentStatus::AKTIF->value]);
        Student::create(['education_unit_id' => $smp->id, 'classroom_id' => $smpClass->id, 'nis' => '2001', 'full_name' => 'Siswa SMP', 'status' => StudentStatus::AKTIF->value]);

        $alumnus = Alumnus::create(['education_unit_id' => $smp->id, 'full_name' => 'Alumni SMP', 'graduation_year' => '2024']);
        $docType = LegalizationDocumentType::query()->firstOrFail();
        LegalizationRequest::create([
            'request_number' => 'LEG-20261203-TEST1',
            'alumnus_id' => $alumnus->id,
            'education_unit_id' => $smp->id,
            'document_type_id' => $docType->id,
            'purpose' => 'Kerja',
            'quantity' => 2,
            'status' => LegalizationStatus::DIAJUKAN->value,
        ]);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        // Full foundation dashboard
        $this->actingAs($adminYayasan)
            ->get(route('admin-yayasan.dashboard', [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboards/admin-yayasan')
                ->where('overview.units_count', 6)
                ->where('overview.active_students_count', 2)
                ->where('overview.alumni_count', 1)
                ->where('overview.legalization_count', 1)
                ->where('ahpSummary.final_status.ready', false)
                ->where('corePlatformStatus.configured', false)
                ->where('corePlatformStatus.status', 'awaiting_documentation')
            );

        // Filter by SMP unit returns only SMP counts
        $this->actingAs($adminYayasan)
            ->get(route('admin-yayasan.dashboard', [
                'education_unit_id' => $smp->id,
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.active_students_count', 1)
                ->where('overview.alumni_count', 1)
            );

        // CorePlatformIntegrationService blocks outbound requests when unconfigured
        /** @var CorePlatformIntegrationService $coreService */
        $coreService = app(CorePlatformIntegrationService::class);
        $resp = $coreService->sendAuthorizedRequest('GET', 'ping');
        $this->assertFalse($resp['ok']);
        $this->assertSame('blocked_unconfigured', $resp['status']);
    }

    public function test_admin_sekolah_guru_siswa_and_alumni_dashboards_respect_scope_and_real_data(): void
    {
        $tk = EducationUnit::query()->where('code', 'TK')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $classA = Classroom::create(['education_unit_id' => $smp->id, 'academic_year_id' => $year->id, 'academic_year' => $year->name, 'name' => 'VII-A']);
        $classB = Classroom::create(['education_unit_id' => $smp->id, 'academic_year_id' => $year->id, 'academic_year' => $year->name, 'name' => 'VII-B']);
        $smaClass = Classroom::create(['education_unit_id' => $sma->id, 'academic_year_id' => $year->id, 'academic_year' => $year->name, 'name' => 'X-A']);

        $subject = Subject::create(['education_unit_id' => $smp->id, 'code' => 'SMP-MTK', 'name' => 'Matematika', 'default_kkm' => 75]);

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create(['user_id' => $guruUser->id, 'education_unit_id' => $smp->id, 'full_name' => $guruUser->name]);
        TeacherAssignment::create(['teacher_id' => $teacher->id, 'classroom_id' => $classA->id, 'subject_id' => $subject->id]);

        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $studentA = Student::create(['user_id' => $siswaUser->id, 'education_unit_id' => $smp->id, 'classroom_id' => $classA->id, 'nis' => '3001', 'full_name' => 'Siswa A', 'status' => StudentStatus::AKTIF->value]);
        Student::create(['education_unit_id' => $smp->id, 'classroom_id' => $classB->id, 'nis' => '3002', 'full_name' => 'Siswa B', 'status' => StudentStatus::AKTIF->value]);
        Student::create(['education_unit_id' => $sma->id, 'classroom_id' => $smaClass->id, 'nis' => '4001', 'full_name' => 'Siswa SMA', 'status' => StudentStatus::AKTIF->value]);

        // Below-KKM grade for studentA
        Grade::create([
            'student_id' => $studentA->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'final_score' => 65,
            'kkm_snapshot' => 75,
            'is_passed' => false,
        ]);

        // 1 hadir attendance for studentA
        $sess = AttendanceSession::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'attendance_date' => '2026-10-05',
            'session_type' => 'harian',
        ]);
        Attendance::create([
            'attendance_session_id' => $sess->id,
            'student_id' => $studentA->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'attendance_date' => '2026-10-05',
            'session_type' => 'harian',
            'status' => AttendanceStatus::HADIR->value,
        ]);

        // Admin Sekolah SMP sees 2 SMP students & non-null riskSummary
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $this->actingAs($adminSmp)
            ->get(route('admin-sekolah.dashboard', ['academic_year_id' => $year->id, 'semester_id' => $ganjil->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboards/admin-sekolah')
                ->where('academicSummary.active_students_count', 2)
                ->where('academicSummary.grades.average_score', 65)
                ->where('academicSummary.attendance.attendance_percentage', 100)
                ->whereNotNull('riskSummary')
            );

        // Admin Sekolah TK does NOT see riskSummary (null)
        $adminTk = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $tk)->create();
        $this->actingAs($adminTk)
            ->get(route('admin-sekolah.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('riskSummary', null)
            );

        // Guru sees only assigned classA (1 student), attentionStudents = 1
        $this->actingAs($guruUser)
            ->get(route('guru.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboards/guru')
                ->where('summary.classroomsCount', 1)
                ->where('summary.studentsCount', 1)
                ->has('summary.attentionStudents', 1)
                ->whereNotNull('summary.riskSummary')
            );

        // Siswa sees personal academicSummary
        $this->actingAs($siswaUser)
            ->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboards/siswa')
                ->where('academicSummary.gradeSummary.average_score', 65)
                ->where('academicSummary.attendanceSummary.attendance_percentage', 100)
            );

        // Alumni sees personal completeness & empty history safely without active student/risk data
        $alumniUser = User::factory()->withRole(UserRole::ALUMNI, $smp)->create();
        Alumnus::create([
            'user_id' => $alumniUser->id,
            'education_unit_id' => $smp->id,
            'full_name' => $alumniUser->name,
            'graduation_year' => '2024',
            'phone' => '081200000001',
            'email' => $alumniUser->email,
        ]);

        $this->actingAs($alumniUser)
            ->get(route('alumni.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboards/alumni')
                ->where('profileCompleteness.filled', 2)
                ->where('legalizationCount', 0)
            );
    }
}
