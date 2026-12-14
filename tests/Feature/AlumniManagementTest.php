<?php

namespace Tests\Feature;

use App\Enums\LegalizationStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\AlumniProfileChangeRequest;
use App\Models\Alumnus;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\LegalizationDocumentType;
use App\Models\LegalizationRequest;
use App\Models\LegalizationRequestHistory;
use App\Models\Student;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyResponse;
use App\Models\User;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\LegalizationDocumentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AlumniManagementTest extends TestCase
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
        ]);
    }

    public function test_admin_yayasan_and_sekolah_alumni_management_student_conversion_and_account_creation(): void
    {
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();

        $smaClass = Classroom::create([
            'education_unit_id' => $sma->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'XII-IPA-1',
        ]);

        $graduatedStudent = Student::create([
            'education_unit_id' => $sma->id,
            'classroom_id' => $smaClass->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '2401001',
            'nisn' => '0081234567',
            'full_name' => 'Raka Yudistira',
            'status' => StudentStatus::LULUS->value,
            'left_at' => '2026-06-15',
        ]);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $adminSma = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sma)->create();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        // Admin Yayasan can convert graduated student to alumni without duplicating
        $this->actingAs($adminYayasan)
            ->post(route('alumni-admin.convert-student', $graduatedStudent->id))
            ->assertRedirect();

        $this->assertDatabaseHas('alumni', [
            'student_id' => $graduatedStudent->id,
            'education_unit_id' => $sma->id,
            'full_name' => 'Raka Yudistira',
            'graduation_year' => '2026',
        ]);

        // Second conversion attempt redirects with error and prevents duplicates
        $this->actingAs($adminYayasan)
            ->post(route('alumni-admin.convert-student', $graduatedStudent->id))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('alumni', 1);

        $rakaAlumnus = Alumnus::query()->where('student_id', $graduatedStudent->id)->firstOrFail();

        // Admin Yayasan can also register manual legacy alumni in SMP
        $this->actingAs($adminYayasan)
            ->post(route('alumni-admin.store'), [
                'education_unit_id' => $smp->id,
                'full_name' => 'Siti Nurhaliza',
                'nis' => '2102005',
                'graduation_year' => '2022',
                'alumni_status' => 'kuliah',
            ])
            ->assertRedirect();

        $sitiAlumnus = Alumnus::query()->where('nis', '2102005')->firstOrFail();

        // Admin Sekolah SMA can view/edit Raka, cannot access Siti (SMP)
        $this->actingAs($adminSma)->get(route('alumni-admin.show', $rakaAlumnus->id))->assertOk();
        $this->actingAs($adminSma)->get(route('alumni-admin.show', $sitiAlumnus->id))->assertForbidden();
        $this->actingAs($adminSmp)->get(route('alumni-admin.show', $rakaAlumnus->id))->assertForbidden();

        // Admin Sekolah SMA creates login account for Raka with secure random password
        $this->actingAs($adminSma)
            ->post(route('alumni-admin.account.store', $rakaAlumnus->id), [
                'mode' => 'create',
                'username' => 'raka.alumni',
                'email' => 'raka.alumni@putraharapan.test',
            ])
            ->assertRedirect();

        $rakaAlumnus->refresh();
        $this->assertNotNull($rakaAlumnus->user_id);
        $this->assertSame(UserRole::ALUMNI->value, $rakaAlumnus->user->role->name);
        $this->assertTrue($rakaAlumnus->user->is_active);

        // Export CSV follows unit scoping
        $exportSmp = $this->actingAs($adminSmp)->get(route('alumni-admin.export'));
        $exportSmp->assertOk();
        $csvSmp = $exportSmp->streamedContent();
        $this->assertStringContainsString('Siti Nurhaliza', $csvSmp);
        $this->assertStringNotContainsString('Raka Yudistira', $csvSmp);
    }

    public function test_alumni_profile_self_update_keeps_administrative_fields_immutable(): void
    {
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        $user1 = User::factory()->withRole(UserRole::ALUMNI, $sma)->create([
            'name' => 'Dewi Kartika',
            'email' => 'dewi@putraharapan.test',
        ]);
        $alumnus1 = Alumnus::create([
            'user_id' => $user1->id,
            'education_unit_id' => $sma->id,
            'nis' => '2301010',
            'nisn' => '0079999999',
            'full_name' => 'Dewi Kartika',
            'graduation_year' => '2024',
            'last_class_name' => 'XII-IPS-1',
            'email' => 'dewi@putraharapan.test',
        ]);

        $user2 = User::factory()->withRole(UserRole::ALUMNI, $smp)->create();
        $alumnus2 = Alumnus::create([
            'user_id' => $user2->id,
            'education_unit_id' => $smp->id,
            'full_name' => 'Bagas Putra',
            'graduation_year' => '2023',
        ]);

        // Alumni can view own dashboard & profile, forbidden from viewing another alumnus
        $this->actingAs($user1)->get(route('alumni.dashboard'))->assertOk();
        $this->actingAs($user1)->get(route('alumni.profile.edit'))->assertOk();
        $this->actingAs($user1)->get(route('alumni.show', $alumnus2->id))->assertForbidden();

        // Alumni attempts to submit administrative fields alongside contact fields: administrative fields must remain untouched
        $this->actingAs($user1)
            ->patch(route('alumni.profile.update'), [
                'phone' => '081234567890',
                'email' => 'dewi.baru@putraharapan.test',
                'address' => 'Purwokerto Timur',
                'current_activity' => 'Mahasiswa Kedokteran',
                'job_title' => 'Mahasiswa S1',
                'institution_name' => 'Unsoed',
                'graduation_year' => '2000',
                'nis' => '9999999',
                'education_unit_id' => $smp->id,
            ])
            ->assertRedirect();

        $alumnus1->refresh();
        $user1->refresh();
        $this->assertSame('081234567890', $alumnus1->phone);
        $this->assertSame('dewi.baru@putraharapan.test', $alumnus1->email);
        $this->assertSame('dewi.baru@putraharapan.test', $user1->email);
        $this->assertSame('Unsoed', $alumnus1->institution_name);
        // Administrative identity remains unchanged
        $this->assertSame('2024', $alumnus1->graduation_year);
        $this->assertSame('2301010', $alumnus1->nis);
        $this->assertSame($sma->id, $alumnus1->education_unit_id);

        // Alumni can submit formal administrative correction request, approved by admin
        $this->actingAs($user1)
            ->post(route('alumni.profile.request-change'), [
                'field_name' => 'last_class_name',
                'requested_value' => 'XII-IPS-2',
                'reason' => 'Sesuai buku induk dan ijazah',
            ])
            ->assertRedirect();

        $changeReq = AlumniProfileChangeRequest::query()->where('alumnus_id', $alumnus1->id)->firstOrFail();
        $adminSma = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sma)->create();

        $this->actingAs($adminSma)
            ->post(route('alumni-admin.profile-changes.review', $changeReq->id), [
                'decision' => 'disetujui',
                'admin_notes' => 'Diverifikasi sesuai arsip',
            ])
            ->assertRedirect();

        $this->assertSame('XII-IPS-2', $alumnus1->fresh()->last_class_name);
    }

    public function test_legalization_workflow_history_private_files_and_rbac(): void
    {
        Storage::fake('local');

        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $ijazahType = LegalizationDocumentType::query()->where('code', 'IJAZAH')->firstOrFail();

        $alumniUser1 = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();
        $alumnus1 = Alumnus::create([
            'user_id' => $alumniUser1->id,
            'education_unit_id' => $sma->id,
            'full_name' => 'Nadia Putri',
            'graduation_year' => '2025',
        ]);

        $alumniUser2 = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();
        Alumnus::create([
            'user_id' => $alumniUser2->id,
            'education_unit_id' => $sma->id,
            'full_name' => 'Other Alumni',
            'graduation_year' => '2025',
        ]);

        $adminSma = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sma)->create();
        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $guru = User::factory()->withRole(UserRole::GURU, $sma)->create();
        $siswa = User::factory()->withRole(UserRole::SISWA, $sma)->create();

        // Alumni submits legalization with supporting PDF in private storage
        $supportingPdf = UploadedFile::fake()->create('ijazah-asli.pdf', 200, 'application/pdf');
        $this->actingAs($alumniUser1)
            ->post(route('alumni.legalization.store'), [
                'document_type_id' => $ijazahType->id,
                'purpose' => 'Pendaftaran Beasiswa',
                'quantity' => 3,
                'supporting_file' => $supportingPdf,
            ])
            ->assertRedirect();

        $legalization = LegalizationRequest::query()->where('alumnus_id', $alumnus1->id)->firstOrFail();
        $this->assertSame(LegalizationStatus::DIAJUKAN->value, $legalization->status);
        $this->assertNotNull($legalization->supporting_file_path);
        Storage::disk('local')->assertExists($legalization->supporting_file_path);

        // Another alumni, admin of another unit, guru, and siswa cannot view or download the private document
        $this->actingAs($alumniUser2)->get(route('alumni.legalization.show', $legalization->id))->assertForbidden();
        $this->actingAs($alumniUser2)->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'supporting']))->assertForbidden();
        $this->actingAs($adminSmp)->get(route('alumni-admin.legalization.show', $legalization->id))->assertForbidden();
        $this->actingAs($adminSmp)->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'supporting']))->assertForbidden();
        $this->actingAs($guru)->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'supporting']))->assertForbidden();
        $this->actingAs($siswa)->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'supporting']))->assertForbidden();

        // Authorized Admin SMA can download supporting file, process status, and upload result file
        $this->actingAs($adminSma)
            ->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'supporting']))
            ->assertOk();

        $resultPdf = UploadedFile::fake()->create('ijazah-legalisir.pdf', 250, 'application/pdf');
        $this->actingAs($adminSma)
            ->post(route('alumni-admin.legalization.process', $legalization->id), [
                'status' => LegalizationStatus::SELESAI->value,
                'admin_notes' => 'Telah dilegalisasi resmi oleh kepala sekolah.',
                'result_file' => $resultPdf,
            ])
            ->assertRedirect();

        $legalization->refresh();
        $this->assertSame(LegalizationStatus::SELESAI->value, $legalization->status);
        Storage::disk('local')->assertExists($legalization->result_file_path);
        $this->assertSame(2, LegalizationRequestHistory::query()->where('legalization_request_id', $legalization->id)->count());

        // Owner alumni can download the finalized result document
        $this->actingAs($alumniUser1)
            ->get(route('legalization.file', ['legalizationRequest' => $legalization->id, 'kind' => 'result']))
            ->assertOk();
    }

    public function test_tracer_study_creation_submission_lock_revision_and_recap(): void
    {
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $alumniUser = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();
        $alumnus = Alumnus::create([
            'user_id' => $alumniUser->id,
            'education_unit_id' => $sma->id,
            'nis' => '2305001',
            'full_name' => 'Fikri Ramadhan',
            'graduation_year' => '2025',
        ]);

        // Second target alumnus who has not filled yet
        Alumnus::create([
            'education_unit_id' => $sma->id,
            'nis' => '2305002',
            'full_name' => 'Tari Anggraini',
            'graduation_year' => '2025',
        ]);

        // Create Tracer Study period with dynamic questions
        $this->actingAs($adminYayasan)
            ->post(route('alumni-admin.tracer.store'), [
                'title' => 'Tracer Study SMA 2025',
                'education_unit_id' => $sma->id,
                'target_graduation_years' => ['2025'],
                'is_active' => true,
                'questions' => [
                    [
                        'question_text' => 'Status saat ini',
                        'question_type' => 'single_choice',
                        'is_required' => true,
                        'options' => ['Bekerja', 'Kuliah'],
                    ],
                    [
                        'question_text' => 'Kepuasan layanan sekolah',
                        'question_type' => 'rating_scale',
                        'is_required' => true,
                    ],
                    [
                        'question_text' => 'Nama kampus atau instansi',
                        'question_type' => 'short_text',
                        'is_required' => false,
                    ],
                ],
            ])
            ->assertRedirect();

        $period = TracerStudyPeriod::query()->with('questions')->where('title', 'Tracer Study SMA 2025')->firstOrFail();
        $q1 = $period->questions[0];
        $q2 = $period->questions[1];
        $q3 = $period->questions[2];

        // Alumni saves draft first
        $this->actingAs($alumniUser)
            ->post(route('alumni.tracer-study.submit', $period->id), [
                'action' => 'draft',
                'answers' => [
                    $q1->id => 'kuliah',
                    $q2->id => '5',
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tracer_study_responses', [
            'tracer_study_period_id' => $period->id,
            'alumnus_id' => $alumnus->id,
            'status' => 'draft',
        ]);

        // Alumni submits final answers
        $this->actingAs($alumniUser)
            ->post(route('alumni.tracer-study.submit', $period->id), [
                'action' => 'submit',
                'answers' => [
                    $q1->id => 'kuliah',
                    $q2->id => '5',
                    $q3->id => 'ITB Bandung',
                ],
            ])
            ->assertRedirect();

        $response = TracerStudyResponse::query()
            ->where('tracer_study_period_id', $period->id)
            ->where('alumnus_id', $alumnus->id)
            ->firstOrFail();
        $this->assertSame('submitted', $response->status);

        // Duplicate final submission without admin revision permission is rejected
        $this->actingAs($alumniUser)
            ->post(route('alumni.tracer-study.submit', $period->id), [
                'action' => 'submit',
                'answers' => [
                    $q1->id => 'bekerja',
                    $q2->id => '4',
                ],
            ])
            ->assertSessionHasErrors('action');

        // Admin grants revision, allowing alumni to re-submit
        $this->actingAs($adminYayasan)
            ->patch(route('alumni-admin.tracer.grant-revision', ['period' => $period->id, 'response' => $response->id]))
            ->assertRedirect();

        $this->actingAs($alumniUser)
            ->post(route('alumni.tracer-study.submit', $period->id), [
                'action' => 'submit',
                'answers' => [
                    $q1->id => 'bekerja',
                    $q2->id => '4',
                    $q3->id => 'PT Teknologi Nusantara',
                ],
            ])
            ->assertRedirect();

        // Admin recap verifies exact non-fake numbers: 2 target, 1 submitted, 1 unfilled, 50% rate
        $this->actingAs($adminYayasan)
            ->get(route('alumni-admin.tracer.show', $period->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('alumni-admin/tracer-study/show')
                ->where('report.target_count', 2)
                ->where('report.submitted_count', 1)
                ->where('report.not_filled_count', 1)
                ->where('report.response_rate', 50)
            );

        // Export CSV tracer study succeeds for Admin Yayasan
        $exportTracer = $this->actingAs($adminYayasan)
            ->get(route('alumni-admin.tracer.show', ['period' => $period->id, 'export' => 'csv']));
        $exportTracer->assertOk();
        $this->assertStringContainsString('PT Teknologi Nusantara', $exportTracer->streamedContent());

        // Guru & Siswa are strictly blocked from alumni administration and alumni portal
        $guru = User::factory()->withRole(UserRole::GURU, $sma)->create();
        $siswa = User::factory()->withRole(UserRole::SISWA, $sma)->create();

        $this->actingAs($guru)->get(route('alumni-admin.index'))->assertForbidden();
        $this->actingAs($guru)->get(route('alumni.dashboard'))->assertForbidden();
        $this->actingAs($siswa)->get(route('alumni-admin.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('alumni.dashboard'))->assertForbidden();

        // Alumni is blocked from student/grade/attendance management routes
        $this->actingAs($alumniUser)->get(route('students.index'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('grades.index'))->assertForbidden();
        $this->actingAs($alumniUser)->get(route('attendance.index'))->assertForbidden();
    }
}
