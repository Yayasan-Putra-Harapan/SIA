<?php

namespace Tests\Feature;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleManagementTest extends TestCase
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

    public function test_admin_can_manage_schedules_with_conflict_and_unit_isolation(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $semester = Semester::query()->where('academic_year_id', $year->id)->firstOrFail();

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $adminSma = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sma)->create();

        $classSmp = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'VII-A',
            'academic_year' => $year->name,
        ]);
        $classSmpB = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'VII-B',
            'academic_year' => $year->name,
        ]);
        $subMath = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-MTK',
            'name' => 'Matematika',
            'default_kkm' => 75,
        ]);
        $teacher = Teacher::create([
            'education_unit_id' => $smp->id,
            'full_name' => 'Budi Santoso',
            'is_active' => true,
        ]);

        // Admin SMP membuat jadwal hari Senin 07:15-08:30
        $this->actingAs($adminSmp)
            ->post(route('schedules.store'), [
                'education_unit_id' => $smp->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classSmp->id,
                'subject_id' => $subMath->id,
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'start_time' => '07:15',
                'end_time' => '08:30',
                'room' => 'Ruang 7A',
            ])
            ->assertRedirect();

        $this->assertSame(1, ClassSchedule::count());

        // Bentrok guru di kelas berbeda pada jam yang sama ditolak
        $this->actingAs($adminSmp)
            ->post(route('schedules.store'), [
                'education_unit_id' => $smp->id,
                'academic_year_id' => $year->id,
                'classroom_id' => $classSmpB->id,
                'subject_id' => $subMath->id,
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'start_time' => '07:30',
                'end_time' => '08:45',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, ClassSchedule::count());

        // Admin SMA tidak boleh menghapus jadwal SMP
        $sched = ClassSchedule::firstOrFail();
        $this->actingAs($adminSma)
            ->delete(route('schedules.destroy', $sched->id))
            ->assertForbidden();
    }

    public function test_siswa_and_guru_only_see_their_own_monday_to_saturday_schedules(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();

        $classA = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'IX-A',
            'academic_year' => $year->name,
        ]);
        $classB = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'name' => 'IX-B',
            'academic_year' => $year->name,
        ]);

        $subMath = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-MTK2',
            'name' => 'Matematika',
            'default_kkm' => 75,
        ]);
        $subIpa = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-IPA2',
            'name' => 'IPA Terpadu',
            'default_kkm' => 75,
        ]);

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create([
            'user_id' => $guruUser->id,
            'education_unit_id' => $smp->id,
            'full_name' => 'Guru Ampuan',
            'is_active' => true,
        ]);
        $otherTeacher = Teacher::create([
            'education_unit_id' => $smp->id,
            'full_name' => 'Guru Lain',
            'is_active' => true,
        ]);

        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classA->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '9911001',
            'full_name' => 'Siswa Kelas IX-A',
            'status' => StudentStatus::AKTIF->value,
        ]);

        ClassSchedule::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'classroom_id' => $classA->id,
            'subject_id' => $subMath->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'start_time' => '07:15:00',
            'end_time' => '08:30:00',
        ]);
        ClassSchedule::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'classroom_id' => $classB->id,
            'subject_id' => $subIpa->id,
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 6,
            'start_time' => '08:30:00',
            'end_time' => '09:45:00',
        ]);

        // Siswa hanya melihat jadwal kelas IX-A dan dilarang akses /jadwal admin
        $this->actingAs($siswaUser)->get(route('siswa.schedule'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('schedules', 1));
        $this->actingAs($siswaUser)->get(route('siswa.dashboard'))->assertOk();
        $this->actingAs($siswaUser)->get(route('schedules.index'))->assertForbidden();

        // Guru hanya melihat jadwal mengajarnya sendiri
        $this->actingAs($guruUser)->get(route('guru.schedule'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('schedules', 1));
        $this->actingAs($guruUser)->get(route('guru.dashboard'))->assertOk();
        $this->actingAs($guruUser)->get(route('schedules.index'))->assertForbidden();

        // PDF Jadwal dapat diunduh untuk Siswa & Guru
        $siswaPdf = $this->actingAs($siswaUser)->get(route('siswa.schedule.pdf'));
        $siswaPdf->assertOk();
        $siswaPdf->assertHeader('content-type', 'application/pdf');

        $guruPdf = $this->actingAs($guruUser)->get(route('guru.schedule.pdf'));
        $guruPdf->assertOk();
        $guruPdf->assertHeader('content-type', 'application/pdf');
    }
}
