<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceHistory;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\SchoolHoliday;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\AcademicAttendanceService;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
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

    public function test_guru_can_input_and_update_attendance_for_assigned_classroom_only_and_logs_history(): void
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

        $subject = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-MTK',
            'name' => 'Matematika',
            'default_kkm' => 75,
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
            'subject_id' => $subject->id,
            'is_homeroom' => true,
        ]);

        $studentA1 = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2601001',
            'full_name' => 'Andi Pratama',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $studentA2 = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2601002',
            'full_name' => 'Budi Santoso',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $studentB1 = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classB->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2601003',
            'full_name' => 'Citra Dewi',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Unfilled input screen must NOT default students to hadir
        $this->actingAs($guruUser)
            ->get(route('attendance.input', [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classA->id,
                'attendance_date' => '2026-10-12',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/input')
                ->has('roster', 2)
                ->where('roster.0.status', '')
                ->where('roster.1.status', '')
            );

        // Save bulk attendance for assigned classA
        $this->actingAs($guruUser)
            ->post(route('attendance.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classA->id,
                'attendance_date' => '2026-10-12',
                'reason' => 'Input awal kelas VII-A',
                'records' => [
                    ['student_id' => $studentA1->id, 'status' => AttendanceStatus::HADIR->value, 'notes' => null],
                    ['student_id' => $studentA2->id, 'status' => AttendanceStatus::SAKIT->value, 'notes' => 'Demam'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('attendances', 2);
        $this->assertDatabaseHas('attendances', [
            'student_id' => $studentA1->id,
            'attendance_date' => '2026-10-12',
            'status' => 'hadir',
        ]);
        $this->assertDatabaseHas('attendances', [
            'student_id' => $studentA2->id,
            'attendance_date' => '2026-10-12',
            'status' => 'sakit',
        ]);

        // Re-submitting same date updates existing row instead of duplicating
        $this->actingAs($guruUser)
            ->post(route('attendance.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classA->id,
                'attendance_date' => '2026-10-12',
                'reason' => 'Koreksi kehadiran Budi',
                'records' => [
                    ['student_id' => $studentA1->id, 'status' => AttendanceStatus::HADIR->value, 'notes' => null],
                    ['student_id' => $studentA2->id, 'status' => AttendanceStatus::IZIN->value, 'notes' => 'Acara keluarga'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('attendances', 2);
        $attendanceA2 = Attendance::query()->where('student_id', $studentA2->id)->firstOrFail();
        $this->assertSame('izin', $attendanceA2->status);
        $this->assertDatabaseHas('attendance_histories', [
            'attendance_id' => $attendanceA2->id,
            'previous_status' => 'sakit',
            'new_status' => 'izin',
            'changed_by' => $guruUser->id,
        ]);

        // Individual update endpoint works & logs history
        $this->actingAs($guruUser)
            ->put(route('attendance.update', $attendanceA2->id), [
                'status' => AttendanceStatus::ALPA->value,
                'notes' => 'Tidak ada surat susulan',
                'reason' => 'Verifikasi akhir',
            ])
            ->assertRedirect();

        $this->assertSame('alpa', $attendanceA2->fresh()->status);
        $this->assertSame(3, AttendanceHistory::query()->where('attendance_id', $attendanceA2->id)->count());

        // Guru cannot open or submit for unassigned classB
        $this->actingAs($guruUser)
            ->get(route('attendance.input', [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classB->id,
                'attendance_date' => '2026-10-12',
            ]))
            ->assertForbidden();

        $this->actingAs($guruUser)
            ->post(route('attendance.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $classB->id,
                'attendance_date' => '2026-10-12',
                'records' => [
                    ['student_id' => $studentB1->id, 'status' => 'hadir'],
                ],
            ])
            ->assertForbidden();
    }

    public function test_holiday_calendar_blocks_attendance_input_and_rejects_duplicate_students(): void
    {
        $sd = EducationUnit::query()->where('code', 'SD')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $class = Classroom::create([
            'education_unit_id' => $sd->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'IV-A',
        ]);

        $student = Student::create([
            'education_unit_id' => $sd->id,
            'classroom_id' => $class->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2602001',
            'full_name' => 'Dina Marlina',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $adminSekolah = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sd)->create();

        // Add holiday via SchoolHolidayController
        $this->actingAs($adminSekolah)
            ->post(route('attendance.holidays.store'), [
                'education_unit_id' => $sd->id,
                'holiday_date' => '2026-10-17',
                'type' => 'libur_sekolah',
                'title' => 'Rapat Kerja Guru SD',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('school_holidays', [
            'education_unit_id' => $sd->id,
            'holiday_date' => '2026-10-17',
            'title' => 'Rapat Kerja Guru SD',
        ]);

        // Bulk attendance blocked on holiday date
        $this->actingAs($adminSekolah)
            ->post(route('attendance.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $class->id,
                'attendance_date' => '2026-10-17',
                'records' => [
                    ['student_id' => $student->id, 'status' => 'hadir'],
                ],
            ])
            ->assertSessionHasErrors('attendance_date');

        // Duplicate student_id in payload is rejected
        $this->actingAs($adminSekolah)
            ->post(route('attendance.save-bulk'), [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'classroom_id' => $class->id,
                'attendance_date' => '2026-10-18',
                'records' => [
                    ['student_id' => $student->id, 'status' => 'hadir'],
                    ['student_id' => $student->id, 'status' => 'alpa'],
                ],
            ])
            ->assertSessionHasErrors('records.1.student_id');
    }

    public function test_percentage_calculation_by_period_excludes_unrecorded_days_and_handles_zero_data(): void
    {
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $tk = EducationUnit::query()->where('code', 'TK')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();
        $genap = Semester::query()->where('academic_year_id', $year->id)->where('type', 'genap')->firstOrFail();

        $classSma = Classroom::create([
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'X-IPA-1',
        ]);
        $classTk = Classroom::create([
            'education_unit_id' => $tk->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'TK-B',
        ]);

        $smaStudent = Student::create([
            'education_unit_id' => $sma->id,
            'classroom_id' => $classSma->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2603001',
            'full_name' => 'Eko Saputra',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $zeroDataStudent = Student::create([
            'education_unit_id' => $tk->id,
            'classroom_id' => $classTk->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2603002',
            'full_name' => 'Fajar Kids',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        // October: 2 valid days (both hadir => 100%)
        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classSma->id,
            'attendance_date' => '2026-10-05',
            'records' => [['student_id' => $smaStudent->id, 'status' => 'hadir']],
        ])->assertRedirect();

        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classSma->id,
            'attendance_date' => '2026-10-06',
            'records' => [['student_id' => $smaStudent->id, 'status' => 'hadir']],
        ])->assertRedirect();

        // November: 2 valid days (1 hadir, 1 sakit => 50%)
        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classSma->id,
            'attendance_date' => '2026-11-03',
            'records' => [['student_id' => $smaStudent->id, 'status' => 'hadir']],
        ])->assertRedirect();

        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $classSma->id,
            'attendance_date' => '2026-11-04',
            'records' => [['student_id' => $smaStudent->id, 'status' => 'sakit']],
        ])->assertRedirect();

        // Different semester (Genap): must NOT mix into Ganjil calculation
        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $genap->id,
            'classroom_id' => $classSma->id,
            'attendance_date' => '2027-01-12',
            'records' => [['student_id' => $smaStudent->id, 'status' => 'alpa']],
        ])->assertRedirect();

        /** @var AcademicAttendanceService $service */
        $service = app(AcademicAttendanceService::class);

        $daily = $service->calculateStudentSummary($smaStudent, 'harian', ['date' => '2026-10-05']);
        $this->assertSame(1, $daily['valid_days_count']);
        $this->assertEquals(100.0, $daily['attendance_percentage']);

        $october = $service->calculateStudentSummary($smaStudent, 'bulanan', ['month' => '2026-10']);
        $this->assertSame(2, $october['valid_days_count']);
        $this->assertEquals(100.0, $october['attendance_percentage']);

        $november = $service->calculateStudentSummary($smaStudent, 'bulanan', ['month' => '2026-11']);
        $this->assertSame(2, $november['valid_days_count']);
        $this->assertEquals(50.0, $november['attendance_percentage']);

        $ganjilSummary = $service->calculateStudentSemesterSummary($smaStudent, $year->id, $ganjil->id);
        $this->assertSame(4, $ganjilSummary['valid_days_count']);
        $this->assertSame(3, $ganjilSummary['hadir_count']);
        $this->assertSame(1, $ganjilSummary['sakit_count']);
        $this->assertEquals(75.0, $ganjilSummary['attendance_percentage']);
        $this->assertTrue($ganjilSummary['risk_analysis_eligible']);

        // Zero attendance records => null (unavailable), NEVER 0%
        $emptySummary = $service->calculateStudentSemesterSummary($zeroDataStudent, $year->id, $ganjil->id);
        $this->assertSame(0, $emptySummary['valid_days_count']);
        $this->assertNull($emptySummary['attendance_percentage']);
        $this->assertFalse($emptySummary['has_data']);
        $this->assertSame('unavailable', $emptySummary['data_status']);
        $this->assertFalse($emptySummary['risk_analysis_eligible']);
    }

    public function test_rbac_unit_scoping_student_readonly_alumni_blocked_and_export_works(): void
    {
        $sd = EducationUnit::query()->where('code', 'SD')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $ganjil = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $sdClass = Classroom::create([
            'education_unit_id' => $sd->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'I-A',
        ]);
        $smpClass = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VIII-A',
        ]);

        $siswaUser = User::factory()->withRole(UserRole::SISWA, $sd)->create();
        $sdStudent = Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $sd->id,
            'classroom_id' => $sdClass->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2604001',
            'full_name' => 'Gita Permata',
            'status' => StudentStatus::AKTIF->value,
        ]);
        $smpStudent = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $smpClass->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2604002',
            'full_name' => 'Hadi Wijaya',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $adminSd = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sd)->create();
        $alumniUser = User::factory()->withRole(UserRole::ALUMNI)->create();

        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $sdClass->id,
            'attendance_date' => '2026-10-10',
            'records' => [['student_id' => $sdStudent->id, 'status' => 'hadir']],
        ])->assertRedirect();

        $this->actingAs($adminYayasan)->post(route('attendance.save-bulk'), [
            'academic_year_id' => $year->id,
            'semester_id' => $ganjil->id,
            'classroom_id' => $smpClass->id,
            'attendance_date' => '2026-10-10',
            'records' => [['student_id' => $smpStudent->id, 'status' => 'alpa']],
        ])->assertRedirect();

        $smpAttendance = Attendance::query()->where('student_id', $smpStudent->id)->firstOrFail();

        // Admin Sekolah SD cannot view or edit SMP attendance
        $this->actingAs($adminSd)->get(route('attendance.show', $smpAttendance->id))->assertForbidden();
        $this->actingAs($adminSd)->put(route('attendance.update', $smpAttendance->id), ['status' => 'hadir'])->assertForbidden();

        // Export CSV for Admin SD only includes SD student
        $exportResponse = $this->actingAs($adminSd)->get(route('attendance.export'));
        $exportResponse->assertOk();
        $csv = $exportResponse->streamedContent();
        $this->assertStringContainsString('Gita Permata', $csv);
        $this->assertStringNotContainsString('Hadi Wijaya', $csv);

        // Siswa can view read-only own attendance
        $this->actingAs($siswaUser)
            ->get(route('siswa.attendance', [
                'academic_year_id' => $year->id,
                'semester_id' => $ganjil->id,
                'period_type' => 'semester',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('siswa/attendance')
                ->where('summary.valid_days_count', 1)
                ->where('summary.attendance_percentage', 100)
                ->has('records', 1)
            );

        // Siswa is forbidden from management endpoints
        $this->actingAs($siswaUser)->get(route('attendance.index'))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('attendance.input'))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('attendance.recap'))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('attendance.holidays.index'))->assertForbidden();

        // Alumni is forbidden from all attendance routes
        $this->actingAs($alumniUser)->get(route('attendance.index'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('attendance.recap'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('siswa.attendance'))->assertForbidden();
    }
}
