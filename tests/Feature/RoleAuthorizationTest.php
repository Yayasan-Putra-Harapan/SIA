<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
        ]);
    }

    public function test_guests_cannot_access_any_role_dashboard(): void
    {
        $routes = [
            '/admin-yayasan/dashboard',
            '/admin-sekolah/dashboard',
            '/guru/dashboard',
            '/siswa/dashboard',
            '/alumni/dashboard',
        ];

        foreach ($routes as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_each_role_is_redirected_to_its_corresponding_dashboard_on_login(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        $cases = [
            [UserRole::ADMIN_YAYASAN, null, 'admin-yayasan.dashboard'],
            [UserRole::ADMIN_SEKOLAH, $smp, 'admin-sekolah.dashboard'],
            [UserRole::GURU, $smp, 'guru.dashboard'],
            [UserRole::SISWA, $smp, 'siswa.dashboard'],
            [UserRole::ALUMNI, $smp, 'alumni.dashboard'],
        ];

        foreach ($cases as [$role, $unit, $expectedRoute]) {
            $user = User::factory()->withRole($role, $unit)->create();

            $response = $this->post('/login', [
                'login' => $user->username,
                'password' => 'password',
            ]);

            $response->assertRedirect(route($expectedRoute, absolute: false));
            $this->post('/logout');
        }
    }

    public function test_admin_yayasan_can_access_foundation_routes_but_not_other_role_portals(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $this->actingAs($adminYayasan)->get('/admin-yayasan/dashboard')->assertOk();
        $this->actingAs($adminYayasan)->get('/admin-yayasan/unit-pendidikan')->assertOk();
        $this->actingAs($adminYayasan)->get('/admin-yayasan/pengguna')->assertOk();
        $this->actingAs($adminYayasan)->get('/admin-yayasan/analisis-risiko')->assertOk();

        $this->actingAs($adminYayasan)->get('/admin-sekolah/dashboard')->assertForbidden();
        $this->actingAs($adminYayasan)->get('/guru/dashboard')->assertForbidden();
        $this->actingAs($adminYayasan)->get('/siswa/dashboard')->assertForbidden();
        $this->actingAs($adminYayasan)->get('/alumni/dashboard')->assertForbidden();
    }

    public function test_admin_sekolah_is_restricted_to_assigned_unit_and_risk_eligible_levels(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $tk = EducationUnit::query()->where('code', 'TK')->firstOrFail();

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $adminTk = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $tk)->create();

        // Admin SMP dapat mengakses unit SMP dan analisis risiko SMP
        $this->actingAs($adminSmp)->get('/admin-sekolah/dashboard')->assertOk();
        $this->actingAs($adminSmp)->get("/admin-sekolah/unit/{$smp->id}")->assertOk();
        $this->actingAs($adminSmp)->get('/admin-sekolah/analisis-risiko')->assertOk();

        // Admin SMP ditolak mengakses unit SMA atau rute Admin Yayasan
        $this->actingAs($adminSmp)->get("/admin-sekolah/unit/{$sma->id}")->assertForbidden();
        $this->actingAs($adminSmp)->get('/admin-yayasan/dashboard')->assertForbidden();

        // Admin TK ditolak mengakses analisis risiko (khusus SD, SMP, SMA)
        $this->actingAs($adminTk)->get('/admin-sekolah/dashboard')->assertOk();
        $this->actingAs($adminTk)->get('/admin-sekolah/analisis-risiko')->assertForbidden();
    }

    public function test_guru_can_only_access_assigned_classrooms(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        $assignedClass = Classroom::create([
            'education_unit_id' => $smp->id,
            'name' => 'VII-A',
            'grade_level' => 'VII',
            'academic_year' => '2026/2027',
        ]);

        $otherClass = Classroom::create([
            'education_unit_id' => $smp->id,
            'name' => 'IX-C',
            'grade_level' => 'IX',
            'academic_year' => '2026/2027',
        ]);

        $subject = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-BIN',
            'name' => 'Bahasa Indonesia',
        ]);

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create([
            'user_id' => $guruUser->id,
            'education_unit_id' => $smp->id,
            'nip' => '199001012020011001',
        ]);

        TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'classroom_id' => $assignedClass->id,
            'subject_id' => $subject->id,
            'is_homeroom' => true,
        ]);

        $this->actingAs($guruUser)->get('/guru/dashboard')->assertOk();
        $this->actingAs($guruUser)->get("/guru/kelas/{$assignedClass->id}")->assertOk();
        $this->actingAs($guruUser)->get("/guru/kelas/{$otherClass->id}")->assertForbidden();
        $this->actingAs($guruUser)->get('/admin-sekolah/dashboard')->assertForbidden();
    }

    public function test_siswa_can_only_view_own_profile_and_cannot_access_other_students_or_roles(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        $siswaUser1 = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $student1 = Student::create([
            'user_id' => $siswaUser1->id,
            'education_unit_id' => $smp->id,
            'nis' => '20261001',
        ]);

        $siswaUser2 = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $student2 = Student::create([
            'user_id' => $siswaUser2->id,
            'education_unit_id' => $smp->id,
            'nis' => '20261002',
        ]);

        $this->actingAs($siswaUser1)->get('/siswa/dashboard')->assertOk();
        $this->actingAs($siswaUser1)->get("/siswa/profil/{$student1->id}")->assertOk();
        $this->actingAs($siswaUser1)->get('/siswa/nilai')->assertOk();
        $this->actingAs($siswaUser1)->get('/siswa/absensi')->assertOk();

        $this->actingAs($siswaUser1)->get("/siswa/profil/{$student2->id}")->assertForbidden();
        $this->actingAs($siswaUser1)->get('/guru/dashboard')->assertForbidden();
        $this->actingAs($siswaUser1)->get('/alumni/dashboard')->assertForbidden();
    }

    public function test_alumni_can_access_and_update_own_profile_but_not_other_alumni_or_roles(): void
    {
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();

        $alumniUser1 = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();
        $alumnus1 = Alumnus::create([
            'user_id' => $alumniUser1->id,
            'education_unit_id' => $sma->id,
            'graduation_year' => '2023',
        ]);

        $alumniUser2 = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();
        $alumnus2 = Alumnus::create([
            'user_id' => $alumniUser2->id,
            'education_unit_id' => $sma->id,
            'graduation_year' => '2022',
        ]);

        $this->actingAs($alumniUser1)->get('/alumni/dashboard')->assertOk();
        $this->actingAs($alumniUser1)->get('/alumni/profil')->assertOk();
        $this->actingAs($alumniUser1)->get("/alumni/data/{$alumnus1->id}")->assertOk();
        $this->actingAs($alumniUser1)->get('/alumni/legalisasi')->assertOk();
        $this->actingAs($alumniUser1)->get('/alumni/tracer-study')->assertOk();

        $this->actingAs($alumniUser1)
            ->patch('/alumni/profil', [
                'graduation_year' => '2024',
                'phone' => '081299998888',
                'current_activity' => 'Software Engineer',
                'address' => 'Purwokerto Selatan',
            ])
            ->assertRedirect();

        $alumnus1->refresh();
        $this->assertSame('2023', $alumnus1->graduation_year);
        $this->assertSame('Software Engineer', $alumnus1->current_activity);

        $this->actingAs($alumniUser1)->get("/alumni/data/{$alumnus2->id}")->assertForbidden();
        $this->actingAs($alumniUser1)->get('/siswa/dashboard')->assertForbidden();
        $this->actingAs($alumniUser1)->get('/admin-yayasan/dashboard')->assertForbidden();
    }
}
