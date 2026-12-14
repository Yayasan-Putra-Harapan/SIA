<?php

namespace Tests\Feature;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Student;
use App\Models\StudentStatusHistory;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentManagementTest extends TestCase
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

    public function test_admin_yayasan_can_create_edit_view_and_filter_students_across_all_units(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();

        $smpClass = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-A',
        ]);

        // Tambah siswa ke SMP
        $this->actingAs($adminYayasan)
            ->post(route('students.store'), [
                'education_unit_id' => $smp->id,
                'entry_academic_year_id' => $year->id,
                'classroom_id' => $smpClass->id,
                'nis' => '202607100',
                'nisn' => '0099887766',
                'full_name' => 'Raka Pratama',
                'gender' => 'L',
                'birth_place' => 'Purwokerto',
                'birth_date' => '2013-02-10',
                'status' => StudentStatus::AKTIF->value,
                'father_name' => 'Hendra Pratama',
                'parent_phone' => '081234500001',
            ])
            ->assertRedirect(route('students.index'));

        $student = Student::query()->where('nis', '202607100')->firstOrFail();
        $this->assertSame('Raka Pratama', $student->full_name);
        $this->assertSame('Hendra Pratama', $student->guardian?->father_name);
        $this->assertSame(1, $student->statusHistories()->count());

        // Lihat detail dan index lintas unit
        $this->actingAs($adminYayasan)->get(route('students.index'))->assertOk();
        $this->actingAs($adminYayasan)->get(route('students.show', $student))->assertOk();

        // Update siswa ke unit SMA (tanpa kelas)
        $this->actingAs($adminYayasan)
            ->put(route('students.update', $student), [
                'education_unit_id' => $sma->id,
                'entry_academic_year_id' => $year->id,
                'classroom_id' => null,
                'nis' => '202607100',
                'nisn' => '0099887766',
                'full_name' => 'Raka Pratama Putra',
                'gender' => 'L',
                'status' => StudentStatus::AKTIF->value,
            ])
            ->assertRedirect(route('students.show', $student));

        $this->assertSame($sma->id, $student->fresh()->education_unit_id);
        $this->assertSame('Raka Pratama Putra', $student->fresh()->full_name);
    }

    public function test_prevents_duplicate_nis_and_nisn_and_cross_unit_classroom(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();

        $smaClass = Classroom::create([
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'X-1',
        ]);

        Student::create([
            'education_unit_id' => $smp->id,
            'nis' => '202607200',
            'nisn' => '1122334455',
            'full_name' => 'Siswa Pertama',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Tolak NIS dan NISN duplikat
        $this->actingAs($adminYayasan)
            ->post(route('students.store'), [
                'education_unit_id' => $smp->id,
                'nis' => '202607200',
                'nisn' => '1122334455',
                'full_name' => 'Siswa Duplikat',
                'gender' => 'L',
                'status' => StudentStatus::AKTIF->value,
            ])
            ->assertSessionHasErrors(['nis', 'nisn']);

        // Tolak kelas dari unit yang berbeda
        $this->actingAs($adminYayasan)
            ->post(route('students.store'), [
                'education_unit_id' => $smp->id,
                'classroom_id' => $smaClass->id,
                'nis' => '202607201',
                'full_name' => 'Siswa Lintas Kelas',
                'gender' => 'L',
                'status' => StudentStatus::AKTIF->value,
            ])
            ->assertSessionHasErrors(['classroom_id']);
    }

    public function test_admin_sekolah_guru_siswa_and_alumni_authorization_boundaries(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();

        $smpClassA = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-A',
        ]);
        $smpClassB = Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-B',
        ]);

        $subject = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-IPA',
            'name' => 'IPA',
        ]);

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $teacher = Teacher::create([
            'user_id' => $guruUser->id,
            'education_unit_id' => $smp->id,
            'full_name' => $guruUser->name,
        ]);
        TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'classroom_id' => $smpClassA->id,
            'subject_id' => $subject->id,
        ]);

        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create();
        $studentA = Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $smpClassA->id,
            'nis' => '202607301',
            'nisn' => '3013013011',
            'full_name' => 'Siswa Kelas A',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $studentB = Student::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $smpClassB->id,
            'nis' => '202607302',
            'full_name' => 'Siswa Kelas B',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $studentSma = Student::create([
            'education_unit_id' => $sma->id,
            'nis' => '202610001',
            'full_name' => 'Siswa SMA',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $alumniUser = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();

        // Admin Sekolah SMP boleh melihat siswa SMP, ditolak untuk siswa SMA
        $this->actingAs($adminSmp)->get(route('students.show', $studentA))->assertOk();
        $this->actingAs($adminSmp)->get(route('students.show', $studentSma))->assertForbidden();
        $this->actingAs($adminSmp)->post(route('students.store'), [
            'education_unit_id' => $sma->id,
            'nis' => '202610099',
            'full_name' => 'Lintas Unit',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ])->assertForbidden();

        // Guru hanya boleh melihat siswa pada kelas ampuan (VII-A), ditolak edit dan ditolak melihat VII-B
        $this->actingAs($guruUser)->get(route('students.index'))->assertOk();
        $this->actingAs($guruUser)->get(route('students.show', $studentA))->assertOk();
        $this->actingAs($guruUser)->get(route('students.show', $studentB))->assertForbidden();
        $this->actingAs($guruUser)->get(route('students.create'))->assertForbidden();
        $this->actingAs($guruUser)->get(route('students.edit', $studentA))->assertForbidden();

        // Siswa tidak dapat membuka modul admin siswa, dan hanya boleh melihat serta mengubah kontak profil pribadinya
        $this->actingAs($siswaUser)->get(route('students.index'))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('students.show', $studentA))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('siswa.profile', $studentA))->assertOk();
        $this->actingAs($siswaUser)->get(route('siswa.profile', $studentB))->assertForbidden();

        $this->actingAs($siswaUser)
            ->patch(route('siswa.profile.update'), [
                'phone' => '081111222333',
                'address' => 'Purwokerto Barat',
                'nis' => '99999999',
                'nisn' => '9999999999',
                'status' => StudentStatus::LULUS->value,
                'classroom_id' => $smpClassB->id,
            ])
            ->assertRedirect();

        $studentA->refresh();
        $this->assertSame('081111222333', $studentA->phone);
        $this->assertSame('202607301', $studentA->nis);
        $this->assertSame(StudentStatus::AKTIF->value, $studentA->status);
        $this->assertSame($smpClassA->id, $studentA->classroom_id);

        // Alumni tidak dapat membuka modul siswa aktif
        $this->actingAs($alumniUser)->get(route('students.index'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('students.show', $studentA))->assertForbidden();
    }

    public function test_student_account_creation_single_account_rule_toggle_and_secure_reset(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        $student = Student::create([
            'education_unit_id' => $smp->id,
            'nis' => '202607401',
            'full_name' => 'Nadia Kusuma',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Buat akun login siswa tanpa password tetap berbasis NIS/tgl lahir (auto random + reset link)
        $this->actingAs($adminSmp)
            ->post(route('students.account.store', $student), [
                'mode' => 'create',
                'username' => 'nadia.kusuma',
                'email' => 'nadia.kusuma@putraharapan.sch.id',
            ])
            ->assertSessionHas('account_setup_info');

        $student->refresh();
        $this->assertNotNull($student->user_id);
        $this->assertSame(UserRole::SISWA->value, $student->user->roleSlug());
        $this->assertTrue($student->user->is_active);

        // Satu siswa tidak boleh dibuatkan akun kedua
        $this->actingAs($adminSmp)
            ->post(route('students.account.store', $student), [
                'mode' => 'create',
                'username' => 'nadia.kedua',
                'email' => 'nadia.kedua@putraharapan.sch.id',
            ])
            ->assertSessionHasErrors('mode');

        // Toggle nonaktifkan akun
        $this->actingAs($adminSmp)
            ->patch(route('students.account.toggle-active', $student))
            ->assertRedirect();

        $this->assertFalse($student->user->fresh()->is_active);

        // Buat tautan reset password aman
        $this->actingAs($adminSmp)
            ->post(route('students.account.reset-password', $student))
            ->assertSessionHas('account_setup_info');
    }

    public function test_student_status_history_and_historical_deletion_protection(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        $student = Student::create([
            'education_unit_id' => $smp->id,
            'nis' => '202607501',
            'full_name' => 'Alumni Lulus SMP',
            'gender' => 'L',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Ubah status ke Lulus -> tercatat di riwayat status
        $this->actingAs($adminSmp)
            ->patch(route('students.status.update', $student), [
                'status' => StudentStatus::LULUS->value,
                'effective_date' => '2027-06-15',
                'reason' => 'Lulus tahun ajaran 2026/2027',
            ])
            ->assertRedirect();

        $this->assertSame(StudentStatus::LULUS->value, $student->fresh()->status);
        $this->assertDatabaseHas(StudentStatusHistory::class, [
            'student_id' => $student->id,
            'previous_status' => StudentStatus::AKTIF->value,
            'new_status' => StudentStatus::LULUS->value,
        ]);

        // Siswa berstatus Lulus tidak boleh dihapus
        $this->actingAs($adminSmp)
            ->delete(route('students.destroy', $student))
            ->assertSessionHas('error');

        $this->assertNotNull($student->fresh());
    }

    public function test_csv_import_preview_confirm_and_export_work_safely(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        Classroom::create([
            'education_unit_id' => $smp->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'VII-A',
        ]);

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        $csvContent = implode("\n", [
            'nis,nisn,full_name,gender,birth_place,birth_date,religion,address,phone,email,unit_code,academic_year,classroom_name,status,father_name,mother_name,guardian_name,parent_phone,parent_address',
            '202607801,0111222333,Fajar Nugroho,L,Banyumas,2013-03-01,Islam,Purwokerto,081200001111,fajar@putraharapan.sch.id,SMP,2026/2027,VII-A,aktif,Slamet,Sri,,081200002222,Purwokerto',
            '202607802,0111222334,Lintas Unit Ditolak,P,Banyumas,2013-04-01,Islam,Purwokerto,,,SMA,2026/2027,,aktif,,,,,',
        ]);

        $file = UploadedFile::fake()->createWithContent('siswa.csv', $csvContent);

        // Preview validasi: baris 1 valid (SMP), baris 2 ditolak (SMA di luar unit Admin SMP)
        $this->actingAs($adminSmp)
            ->post(route('students.import.preview'), ['file' => $file])
            ->assertRedirect(route('students.import.index'))
            ->assertSessionHas('student_import_preview');

        // Konfirmasi impor
        $this->actingAs($adminSmp)
            ->post(route('students.import.confirm'))
            ->assertRedirect(route('students.import.index'))
            ->assertSessionHas('student_import_report');

        $this->assertDatabaseHas(Student::class, ['nis' => '202607801', 'full_name' => 'Fajar Nugroho']);
        $this->assertDatabaseMissing(Student::class, ['nis' => '202607802']);

        // Export CSV
        $exportResponse = $this->actingAs($adminSmp)->get(route('students.export'));
        $exportResponse->assertOk();
    }
}
