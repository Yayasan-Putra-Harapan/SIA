<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PromotionDecision;
use App\Enums\ReportCardStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Alumnus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\ReportCardTemplate;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\ReportCardSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportCardManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AcademicYearSeeder::class,
            ReportCardSeeder::class,
        ]);
    }

    public function test_admin_sekolah_can_configure_template_subjects_and_keeps_unit_isolation(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();

        $subjMath = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-MTK',
            'name' => 'Matematika',
            'default_kkm' => 75,
            'is_active' => true,
        ]);
        $subjIndo = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'SMP-BIN',
            'name' => 'Bahasa Indonesia',
            'default_kkm' => 75,
            'is_active' => true,
        ]);

        // Admin SMP dilarang mengubah template SMA
        $this->actingAs($adminSmp)
            ->put(route('report-cards.template.update', $sma->id), [
                'name' => 'Ilegal',
                'foundation_name' => 'YPH',
                'school_name' => 'SMA',
                'report_title' => 'RAPOR',
                'issue_place' => 'Purwokerto',
            ])
            ->assertForbidden();

        // Admin SMP mengatur urutan mapel (Bahasa Indonesia dulu baru Matematika)
        $this->actingAs($adminSmp)
            ->put(route('report-cards.template.update', $smp->id), [
                'name' => 'Template SMP Terkustomisasi',
                'foundation_name' => 'YAYASAN PENDIDIKAN PUTRA HARAPAN PURWOKERTO',
                'school_name' => 'SMP Putra Harapan Purwokerto',
                'school_address' => 'Jl. Pendidikan No. 1 Purwokerto',
                'report_title' => 'LAPORAN HASIL BELAJAR PESERTA DIDIK',
                'issue_place' => 'Purwokerto',
                'principal_name' => 'Drs. Ahmad Hidayat, M.Pd.',
                'show_nisn' => true,
                'show_predicate' => true,
                'show_grade_description' => true,
                'show_extracurricular' => true,
                'show_attendance' => true,
                'show_homeroom_notes' => true,
                'show_promotion_decision' => true,
                'show_parent_signature' => true,
                'predicate_rules' => ReportCardTemplate::defaultPredicateRules(),
                'subjects' => [
                    [
                        'subject_id' => $subjIndo->id,
                        'subject_group' => 'Kelompok Umum',
                        'sort_order' => 1,
                        'is_included' => true,
                    ],
                    [
                        'subject_id' => $subjMath->id,
                        'subject_group' => 'Kelompok Umum',
                        'sort_order' => 2,
                        'is_included' => true,
                    ],
                ],
            ])
            ->assertRedirect();

        $template = ReportCardTemplate::query()
            ->where('education_unit_id', $smp->id)
            ->where('is_active', true)
            ->firstOrFail();

        $this->assertSame('SMP Putra Harapan Purwokerto', $template->school_name);
        $this->assertDatabaseHas('report_card_template_subjects', [
            'report_card_template_id' => $template->id,
            'subject_id' => $subjIndo->id,
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('report_card_template_subjects', [
            'report_card_template_id' => $template->id,
            'subject_id' => $subjMath->id,
            'sort_order' => 2,
        ]);
    }

    public function test_completeness_validation_publishing_snapshot_correction_and_pdf_download(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $semester = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $adminSmp = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create();
        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create(['name' => 'Wali Kelas VII-A']);
        $guruLain = User::factory()->withRole(UserRole::GURU, $smp)->create(['name' => 'Guru Luar Kelas']);
        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create(['name' => 'Aisyah Putri']);
        $otherSiswaUser = User::factory()->withRole(UserRole::SISWA, $sma)->create(['name' => 'Siswa Lain']);

        $teacher = Teacher::create([
            'user_id' => $guruUser->id,
            'education_unit_id' => $smp->id,
            'full_name' => $guruUser->name,
            'is_active' => true,
        ]);
        Teacher::create([
            'user_id' => $guruLain->id,
            'education_unit_id' => $smp->id,
            'full_name' => $guruLain->name,
            'is_active' => true,
        ]);

        $classroom = Classroom::create([
            'education_unit_id' => $smp->id,
            'name' => 'VII-A',
            'grade_level' => 'VII',
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'homeroom_teacher_id' => $teacher->id,
            'is_active' => true,
        ]);

        $subjectMath = Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'MTK-7',
            'name' => 'Matematika',
            'default_kkm' => 75,
            'is_active' => true,
        ]);

        // Mata pelajaran yang tidak diajarkan di VII-A (mis. kelas IX saja) tidak boleh masuk rapor VII-A
        Subject::create([
            'education_unit_id' => $smp->id,
            'code' => 'EKO-9',
            'name' => 'Ekonomi Lanjut Kelas IX',
            'default_kkm' => 75,
            'is_active' => true,
        ]);

        TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subjectMath->id,
            'is_homeroom' => true,
        ]);

        $student = Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'entry_academic_year_id' => $year->id,
            'full_name' => 'Aisyah Putri',
            'nis' => '202607999',
            'nisn' => '0099887766',
            'gender' => 'P',
            'status' => StudentStatus::AKTIF->value,
        ]);

        Student::create([
            'user_id' => $otherSiswaUser->id,
            'education_unit_id' => $sma->id,
            'full_name' => 'Bima Pratama',
            'nis' => '202610999',
            'status' => StudentStatus::AKTIF->value,
        ]);

        // Sebelum nilai/absensi/catatan lengkap, penerbitan ditolak (validasi)
        $this->actingAs($adminSmp)
            ->post(route('report-cards.publish', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ])
            ->assertSessionHasErrors('publish');

        // Sebelum diterbitkan, siswa tidak boleh melihat rapor / mengunduh PDF
        $this->actingAs($siswaUser)
            ->get(route('report-cards.pdf', [
                'student' => $student->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ]))
            ->assertForbidden();

        // Lengkapi nilai, absensi, ekstrakurikuler yang diikuti, dan catatan wali kelas
        Grade::create([
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subjectMath->id,
            'teacher_id' => $teacher->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'final_score' => 92,
            'kkm_snapshot' => 75,
            'is_passed' => true,
            'notes' => 'Sangat menguasai konsep aljabar.',
        ]);

        $attendanceSession = AttendanceSession::create([
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'teacher_id' => $teacher->id,
            'attendance_date' => '2026-08-10',
            'session_type' => 'harian',
        ]);

        Attendance::create([
            'attendance_session_id' => $attendanceSession->id,
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'teacher_id' => $teacher->id,
            'attendance_date' => '2026-08-10',
            'status' => AttendanceStatus::HADIR->value,
        ]);

        $pramuka = Extracurricular::query()->where('education_unit_id', $smp->id)->where('name', 'Pramuka')->firstOrFail();
        StudentExtracurricular::create([
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'extracurricular_id' => $pramuka->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'participation_note' => 'Aktif kegiatan mingguan',
            'predicate' => 'A',
            'description' => 'Disiplin dan bertanggung jawab.',
            'status' => 'approved',
        ]);

        // Guru luar kelas ditolak mengisi catatan wali kelas
        $this->actingAs($guruLain)
            ->post(route('report-cards.save', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'homeroom_notes' => 'Tidak sah',
            ])
            ->assertForbidden();

        // Wali kelas dapat mengisi catatan wali kelas, namun tidak dapat menerbitkan resmi
        $this->actingAs($guruUser)
            ->post(route('report-cards.save', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'homeroom_notes' => 'Rajin belajar dan santun terhadap guru.',
                'homeroom_recommendation' => 'Teruskan prestasi pada semester genap.',
                'promotion_status' => PromotionDecision::LANJUT_SEMESTER->value,
            ])
            ->assertRedirect();

        $this->actingAs($guruUser)
            ->post(route('report-cards.publish', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ])
            ->assertForbidden();

        // Admin Sekolah menerbitkan rapor resmi
        $this->actingAs($adminSmp)
            ->post(route('report-cards.publish', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ])
            ->assertRedirect();

        $reportCard = ReportCard::query()->where('student_id', $student->id)->firstOrFail();
        $this->assertSame(ReportCardStatus::DITERBITKAN->value, $reportCard->status);
        $this->assertNotNull($reportCard->published_snapshot);

        // Pastikan mapel tidak diajarkan (Ekonomi Lanjut Kelas IX) TIDAK masuk snapshot rapor VII-A
        $snapshotSubjectNames = collect($reportCard->published_snapshot['subjects'])->pluck('name')->all();
        $this->assertContains('Matematika', $snapshotSubjectNames);
        $this->assertNotContains('Ekonomi Lanjut Kelas IX', $snapshotSubjectNames);

        // Koreksi pasca-terbit wajib menyertakan alasan koreksi dan meningkatkan versi
        $this->actingAs($adminSmp)
            ->post(route('report-cards.save', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'homeroom_notes' => 'Perbaikan redaksi catatan.',
            ])
            ->assertSessionHasErrors('correction_reason');

        $this->actingAs($adminSmp)
            ->post(route('report-cards.save', $student->id), [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'homeroom_notes' => 'Rajin belajar, santun, dan berprestasi di kelas.',
                'correction_reason' => 'Penambahan keterangan prestasi kelas.',
            ])
            ->assertRedirect();

        $reportCard->refresh();
        $this->assertSame(2, $reportCard->version);

        // Admin Sekolah & Wali Kelas bisa membuka pratinjau & mengunduh/mencetak PDF rapor siswa yang diampu
        $this->actingAs($adminSmp)
            ->get(route('report-cards.show', ['student' => $student->id, 'academic_year_id' => $year->id, 'semester_id' => $semester->id]))
            ->assertOk();

        $this->actingAs($guruUser)
            ->get(route('report-cards.preview', ['academic_year_id' => $year->id, 'semester_id' => $semester->id]))
            ->assertOk();

        $this->actingAs($guruLain)
            ->get(route('report-cards.show', ['student' => $student->id, 'academic_year_id' => $year->id, 'semester_id' => $semester->id]))
            ->assertForbidden();

        $this->actingAs($adminSmp)
            ->get(route('report-cards.pdf', ['student' => $student->id, 'academic_year_id' => $year->id, 'semester_id' => $semester->id, 'inline' => 1]))
            ->assertOk();

        // Sekarang Siswa dapat membuka halaman rapor dan mengunduh PDF asli A4
        $this->actingAs($siswaUser)
            ->get(route('siswa.report-card'))
            ->assertOk();

        $pdfResponse = $this->actingAs($siswaUser)
            ->get(route('report-cards.pdf', [
                'student' => $student->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ]));

        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        // Siswa lain tetap dilarang mengunduh PDF siswa ini
        $this->actingAs($otherSiswaUser)
            ->get(route('report-cards.pdf', [
                'student' => $student->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ]))
            ->assertForbidden();

        // Alumni yang terhubung ke riwayat siswa juga boleh mengunduh rapor historis terbit (read-only)
        $alumniUser = User::factory()->withRole(UserRole::ALUMNI, $smp)->create();
        Alumnus::create([
            'user_id' => $alumniUser->id,
            'student_id' => $student->id,
            'education_unit_id' => $smp->id,
            'full_name' => $student->full_name,
            'graduation_year' => '2027',
        ]);

        $this->actingAs($alumniUser)
            ->get(route('report-cards.pdf', [
                'student' => $student->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ]))
            ->assertOk();

        // Admin SMP bisa mengunduh seluruh rapor kelas dalam 1 file ZIP berisi PDF
        $zipResponse = $this->actingAs($adminSmp)
            ->get(route('report-cards.class.zip', [
                'classroom' => $classroom->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
            ]));
        $zipResponse->assertOk();
        $zipFile = $zipResponse->getFile();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipFile->getPathname()) === true);
        $this->assertGreaterThanOrEqual(1, $zip->numFiles);
        $this->assertStringEndsWith('.pdf', (string) $zip->getNameIndex(0));
        $zip->close();
    }

    public function test_siswa_can_apply_extracurricular_pending_until_guru_acc_and_edit_or_fix_profile(): void
    {
        Storage::fake('local');

        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $year = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $semester = Semester::query()->where('academic_year_id', $year->id)->where('type', 'ganjil')->firstOrFail();

        $guruUser = User::factory()->withRole(UserRole::GURU, $smp)->create(['name' => 'Pembina Ekstra']);
        $siswaUser = User::factory()->withRole(UserRole::SISWA, $smp)->create(['name' => 'Siti Aisyah']);

        $classroom = Classroom::create([
            'education_unit_id' => $smp->id,
            'name' => 'VII-B',
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $siswaUser->id,
            'education_unit_id' => $smp->id,
            'classroom_id' => $classroom->id,
            'entry_academic_year_id' => $year->id,
            'full_name' => 'Siti Aisyah',
            'nis' => '202607888',
            'status' => StudentStatus::AKTIF->value,
        ]);

        $futsal = Extracurricular::query()->where('education_unit_id', $smp->id)->where('name', 'Futsal')->firstOrFail();

        // Siswa membuka halaman ekstrakurikuler dan mendaftar (status otomatis pending)
        $this->actingAs($siswaUser)
            ->get(route('siswa.extracurriculars'))
            ->assertOk();

        $this->actingAs($siswaUser)
            ->post(route('siswa.extracurriculars.apply'), [
                'extracurricular_id' => $futsal->id,
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'participation_note' => 'Ingin ikut latihan rutin',
            ])
            ->assertRedirect();

        $record = StudentExtracurricular::query()->where('student_id', $student->id)->firstOrFail();
        $this->assertSame('pending', $record->status);

        // Admin Yayasan melihat pengajuan pending di panel Approval Ekstrakurikuler tanpa harus pilih filter unit dulu
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $this->actingAs($adminYayasan)
            ->get(route('extracurriculars.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('report-cards/extracurriculars')
                ->where('totalPendingCount', 1)
                ->has('pendingRecords', 1)
            );

        // Siswa tidak boleh meng-ACC sendiri
        $this->actingAs($siswaUser)
            ->patch(route('extracurriculars.records.review', $record->id), [
                'decision' => 'approved',
            ])
            ->assertForbidden();

        // Guru pembina melakukan ACC
        $this->actingAs($guruUser)
            ->patch(route('extracurriculars.records.review', $record->id), [
                'decision' => 'approved',
                'predicate' => 'Sangat Baik (A)',
            ])
            ->assertRedirect();

        $record->refresh();
        $this->assertSame('approved', $record->status);
        $this->assertSame($guruUser->id, $record->reviewed_by);

        // Siswa edit profil + foto dan ajukan perbaikan data
        $photo = UploadedFile::fake()->image('profil-siswa.jpg', 300, 300);
        $this->actingAs($siswaUser)
            ->patch(route('siswa.profile.update'), [
                'phone' => '081299887766',
                'address' => 'Jl. Jend. Sudirman No. 10 Purwokerto',
                'photo' => $photo,
            ])
            ->assertRedirect();

        $student->refresh();
        $this->assertSame('081299887766', $student->phone);
        $this->assertNotNull($student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);

        $this->actingAs($siswaUser)
            ->get(route('siswa.photo', $student->id))
            ->assertOk();

        // Halaman nilai akademik & absensi siswa menyediakan pengelompokan per kelas/semester dan per bulan
        $this->actingAs($siswaUser)
            ->get(route('siswa.grades'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('siswa/grades')
                ->has('gradeGroups')
            );

        $this->actingAs($siswaUser)
            ->get(route('siswa.attendance'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('siswa/attendance')
                ->has('monthlySummaries')
            );

        $this->actingAs($siswaUser)
            ->post(route('siswa.profile.fix'), [
                'field_name' => 'full_name',
                'requested_value' => 'Siti Aisyah Putri',
                'reason' => 'Sesuai akta kelahiran terbaru',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('student_profile_change_requests', [
            'student_id' => $student->id,
            'field_name' => 'full_name',
            'requested_value' => 'Siti Aisyah Putri',
            'status' => 'pending',
        ]);
    }
}
