<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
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

    public function test_admin_yayasan_can_manage_all_six_education_units_and_prevent_duplicates(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $this->actingAs($adminYayasan)
            ->get(route('master-data.education-units.index'))
            ->assertOk();

        $this->assertSame(6, EducationUnit::query()->count());

        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        // Update detail unit SMP
        $this->actingAs($adminYayasan)
            ->put(route('master-data.education-units.update', $smp), [
                'code' => 'SMP',
                'name' => $smp->name,
                'level' => 'smp',
                'address' => 'Jl. Jenderal Sudirman No. 10, Purwokerto',
                'phone' => '(0281) 631234',
                'is_active' => true,
            ])
            ->assertRedirect(route('master-data.education-units.index'));

        $this->assertSame('Jl. Jenderal Sudirman No. 10, Purwokerto', $smp->fresh()->address);

        // Toggle active status
        $this->actingAs($adminYayasan)
            ->patch(route('master-data.education-units.toggle-active', $smp))
            ->assertRedirect();

        $this->assertFalse($smp->fresh()->is_active);

        // Prevent duplicate unit code
        $this->actingAs($adminYayasan)
            ->post(route('master-data.education-units.store'), [
                'code' => 'SMP',
                'name' => 'SMP Duplikat',
                'level' => 'smp',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_admin_sekolah_is_strictly_restricted_to_assigned_unit(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->firstOrFail();

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        $smaClassroom = Classroom::create([
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'X-A',
            'grade_level' => 'X',
        ]);

        // Admin Sekolah tidak boleh menambah unit baru atau melihat/mengedit unit lain
        $this->actingAs($adminSmp)->get(route('master-data.education-units.create'))->assertForbidden();
        $this->actingAs($adminSmp)->get(route('master-data.education-units.show', $smp))->assertOk();
        $this->actingAs($adminSmp)->get(route('master-data.education-units.show', $sma))->assertForbidden();
        $this->actingAs($adminSmp)->get(route('master-data.education-units.edit', $sma))->assertForbidden();

        // Admin Sekolah tidak boleh mengakses atau memanipulasi kelas unit lain
        $this->actingAs($adminSmp)->get(route('master-data.classrooms.show', $smaClassroom))->assertForbidden();
        $this->actingAs($adminSmp)->post(route('master-data.classrooms.store'), [
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'name' => 'X-B',
        ])->assertForbidden();
    }

    public function test_academic_year_and_semester_activation_validation_and_delete_protection(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $existingYear = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();

        // Format tidak valid ditolak
        $this->actingAs($adminYayasan)
            ->post(route('master-data.academic-years.store'), [
                'name' => '2026/2029',
            ])
            ->assertSessionHasErrors('name');

        // Duplikat ditolak
        $this->actingAs($adminYayasan)
            ->post(route('master-data.academic-years.store'), [
                'name' => '2026/2027',
            ])
            ->assertSessionHasErrors('name');

        // Buat tahun ajaran baru dan aktifkan -> tahun lama menjadi nonaktif
        $this->actingAs($adminYayasan)
            ->post(route('master-data.academic-years.store'), [
                'name' => '2027/2028',
                'is_active' => true,
                'create_default_semesters' => true,
            ])
            ->assertRedirect();

        $newYear = AcademicYear::query()->where('name', '2027/2028')->firstOrFail();
        $this->assertTrue($newYear->is_active);
        $this->assertFalse($existingYear->fresh()->is_active);
        $this->assertSame(2, $newYear->semesters()->count());

        // Aktifkan semester genap pada tahun baru -> semester lain nonaktif
        $genap = $newYear->semesters()->where('type', 'genap')->firstOrFail();
        $this->actingAs($adminYayasan)
            ->patch(route('master-data.semesters.activate', $genap))
            ->assertRedirect();

        $this->assertTrue($genap->fresh()->is_active);
        $this->assertSame(1, Semester::query()->where('is_active', true)->count());

        // Tahun ajaran aktif tidak boleh dihapus
        $this->actingAs($adminYayasan)
            ->delete(route('master-data.academic-years.destroy', $newYear))
            ->assertSessionHas('error');

        $this->assertNotNull($newYear->fresh());
    }

    public function test_classroom_teacher_and_subject_kkm_lifecycle_and_integrity(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create();

        // 1. Tambah guru dan tautkan ke akun login guru yang ada
        $this->actingAs($adminSmp)
            ->post(route('master-data.teachers.store'), [
                'education_unit_id' => $smp->id,
                'user_id' => $guruUser->id,
                'full_name' => 'Siti Aminah, M.Pd.',
                'nip' => '198911202019032001',
                'gender' => 'P',
                'email' => 'siti.aminah@putraharapan.sch.id',
                'is_active' => true,
            ])
            ->assertRedirect(route('master-data.teachers.index'));

        $teacher = Teacher::query()->where('nip', '198911202019032001')->firstOrFail();
        $this->assertSame($guruUser->id, $teacher->user_id);

        // Tidak boleh menautkan akun user yang sama ke guru lain atau akun non-guru
        $this->actingAs($adminSmp)
            ->post(route('master-data.teachers.store'), [
                'education_unit_id' => $smp->id,
                'user_id' => $guruUser->id,
                'full_name' => 'Guru Duplikat Akun',
            ])
            ->assertSessionHasErrors('user_id');

        $this->actingAs($adminSmp)
            ->post(route('master-data.teachers.store'), [
                'education_unit_id' => $smp->id,
                'user_id' => $siswaUser->id,
                'full_name' => 'Bukan Akun Guru',
            ])
            ->assertSessionHasErrors('user_id');

        // 2. Tambah kelas dengan wali kelas pada unit yang sama
        $this->actingAs($adminSmp)
            ->post(route('master-data.classrooms.store'), [
                'education_unit_id' => $smp->id,
                'academic_year_id' => $year->id,
                'name' => 'VII-Unggulan',
                'grade_level' => 'VII',
                'homeroom_teacher_id' => $teacher->id,
                'is_active' => true,
            ])
            ->assertRedirect(route('master-data.classrooms.index'));

        $classroom = Classroom::query()->where('name', 'VII-Unggulan')->firstOrFail();
        $this->assertSame($teacher->id, $classroom->homeroom_teacher_id);

        // Tolak penghapusan kelas yang masih memiliki siswa
        Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'nis' => '20269991',
        ]);

        $this->actingAs($adminSmp)
            ->delete(route('master-data.classrooms.destroy', $classroom))
            ->assertSessionHas('error');

        $this->assertNotNull($classroom->fresh());

        // 3. Tambah mata pelajaran dan atur KKM per tahun ajaran
        $this->actingAs($adminSmp)
            ->post(route('master-data.subjects.store'), [
                'education_unit_id' => $smp->id,
                'code' => 'SMP-IPA',
                'name' => 'Ilmu Pengetahuan Alam',
                'default_kkm' => 78,
                'is_active' => true,
            ])
            ->assertRedirect(route('master-data.subjects.index'));

        $subject = Subject::query()->where('code', 'SMP-IPA')->firstOrFail();
        $this->assertEquals(78.0, $subject->default_kkm);

        // KKM di luar rentang 0-100 ditolak
        $this->actingAs($adminSmp)
            ->post(route('master-data.subjects.kkm.upsert', $subject), [
                'academic_year_id' => $year->id,
                'kkm' => 125,
            ])
            ->assertSessionHasErrors('kkm');

        // Simpan KKM valid untuk tahun ajaran 2026/2027
        $this->actingAs($adminSmp)
            ->post(route('master-data.subjects.kkm.upsert', $subject), [
                'academic_year_id' => $year->id,
                'kkm' => 80,
                'notes' => 'KKM semester aktif SMP',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas(SubjectKkm::class, [
            'subject_id' => $subject->id,
            'academic_year_id' => $year->id,
            'kkm' => 80.00,
        ]);

        // Mata pelajaran yang belum dipakai (misal baru dibuat di SMA oleh Admin Yayasan) dapat dihapus
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $unusedSubject = Subject::create([
            'education_unit_id' => $sma->id,
            'code' => 'SMA-TMP',
            'name' => 'Mata Pelajaran Sementara',
            'default_kkm' => 75,
        ]);

        $this->actingAs($adminYayasan)
            ->delete(route('master-data.subjects.destroy', $unusedSubject))
            ->assertSessionHas('success');

        $this->assertSoftDeleted($unusedSubject);
    }

    public function test_non_admin_roles_cannot_access_master_data_routes(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $guru = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $siswa = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $alumni = User::factory()->withRole(UserRole::ALUMNI, $smp)->create();

        $routes = [
            route('master-data.education-units.index'),
            route('master-data.academic-years.index'),
            route('master-data.classrooms.index'),
            route('master-data.teachers.index'),
            route('master-data.subjects.index'),
        ];

        foreach ([$guru, $siswa, $alumni] as $user) {
            foreach ($routes as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
    }
}
