<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\PromotionDecision;
use App\Enums\ReportCardStatus;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\ReportCardHistory;
use App\Models\ReportCardTemplate;
use App\Models\ReportCardTemplateSubject;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\ReportCardService;
use Illuminate\Database\Seeder;

class ReportCardSeeder extends Seeder
{
    public function run(): void
    {
        $units = EducationUnit::query()->orderBy('id')->get();

        foreach ($units as $unit) {
            $level = strtolower((string) $unit->level);
            $templateKey = 'unit-' . $unit->id;

            $template = ReportCardTemplate::query()->firstOrCreate(
                [
                    'template_key' => $templateKey,
                    'is_active' => true,
                ],
                [
                    'education_unit_id' => $unit->id,
                    'school_level' => $level,
                    'name' => 'Template Rapor ' . $unit->name,
                    'version_number' => 1,
                    'foundation_name' => 'YAYASAN PENDIDIKAN PUTRA HARAPAN PURWOKERTO',
                    'school_name' => $unit->name,
                    'school_address' => $unit->address ?: 'Jl. Pendidikan Putra Harapan, Purwokerto, Banyumas, Jawa Tengah',
                    'school_phone' => $unit->phone ?: '(0281) 635412',
                    'logo_path' => '/images/logo.png',
                    'report_title' => 'LAPORAN HASIL BELAJAR PESERTA DIDIK',
                    'subtitle' => match ($level) {
                        'sd' => 'Satuan Pendidikan Sekolah Dasar (SD)',
                        'smp' => 'Satuan Pendidikan Sekolah Menengah Pertama (SMP)',
                        'sma' => 'Satuan Pendidikan Sekolah Menengah Atas (SMA)',
                        'kb' => 'Satuan Pendidikan Kelompok Bermain (KB)',
                        'tk' => 'Satuan Pendidikan Taman Kanak-Kanak (TK)',
                        default => 'Satuan Pendidikan Boarding School',
                    },
                    'issue_place' => 'Purwokerto',
                    'issue_date' => '2026-12-18',
                    'principal_name' => match ($level) {
                        'sd' => 'Hj. Siti Aminah, S.Pd., M.Pd.',
                        'smp' => 'Drs. Ahmad Hidayat, M.Pd.',
                        'sma' => 'Dr. Hendra Wijaya, M.Pd.',
                        default => 'Kepala Unit ' . $unit->code,
                    },
                    'principal_nip' => null,
                    'show_nisn' => true,
                    'show_birth_info' => true,
                    'show_gender' => true,
                    'show_phase' => in_array($level, ['sd', 'smp', 'sma'], true),
                    'show_student_address' => true,
                    'show_predicate' => in_array($level, ['sd', 'smp', 'sma'], true),
                    'show_grade_description' => true,
                    'show_subject_groups' => $level === 'sma',
                    'show_extracurricular' => in_array($level, ['sd', 'smp', 'sma', 'boarding'], true),
                    'show_attendance' => true,
                    'show_homeroom_notes' => true,
                    'show_promotion_decision' => in_array($level, ['sd', 'smp', 'sma'], true),
                    'show_parent_signature' => true,
                    'predicate_rules' => ReportCardTemplate::defaultPredicateRules(),
                    'notes' => 'Template bawaan jenjang ' . strtoupper($level) . ' yang dapat disesuaikan oleh Admin Sekolah atau Admin Yayasan.',
                ]
            );

            $subjects = Subject::query()
                ->where('education_unit_id', $unit->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            foreach ($subjects as $idx => $subject) {
                ReportCardTemplateSubject::firstOrCreate(
                    [
                        'report_card_template_id' => $template->id,
                        'subject_id' => $subject->id,
                    ],
                    [
                        'subject_group' => $level === 'sma' ? 'Kelompok Mata Pelajaran Umum' : null,
                        'sort_order' => $idx + 1,
                        'is_included' => true,
                    ]
                );
            }

            // Katalog ekstrakurikuler standar bila unit belum memiliki
            if (! Extracurricular::query()->where('education_unit_id', $unit->id)->exists()) {
                $clubs = [
                    ['name' => 'Pramuka', 'coach_name' => 'Kak Arif Nugroho, S.Pd.', 'description' => 'Kegiatan kepramukaan, kepemimpinan, dan kemandirian siswa.'],
                    ['name' => 'Paskibra', 'coach_name' => 'Bpk. Teguh Santoso', 'description' => 'Latihan baris-berbaris, kedisiplinan, dan tata upacara bendera.'],
                    ['name' => 'Futsal', 'coach_name' => 'Bpk. Rizky Ramadhan, S.Or.', 'description' => 'Pembinaan olahraga futsal dan kerja sama tim.'],
                    ['name' => 'Seni Musik', 'coach_name' => 'Ibu Ratna Sari, S.Sn.', 'description' => 'Paduan suara dan ansambel musik sekolah.'],
                    ['name' => 'Tahfidz & Keagamaan', 'coach_name' => 'Ustadz Muhammad Fauzi', 'description' => 'Pembinaan bacaan, hafalan Al-Quran, dan akhlak mulia.'],
                ];

                foreach ($clubs as $club) {
                    Extracurricular::create([
                        'education_unit_id' => $unit->id,
                        'name' => $club['name'],
                        'coach_name' => $club['coach_name'],
                        'description' => $club['description'],
                        'is_active' => true,
                    ]);
                }
            }
        }

        // Pada environment lokal non-unit-test, siapkan satu contoh rapor berlabel Data Pengujian agar langsung dapat ditinjau.
        if (! app()->runningUnitTests()) {
            $this->seedLocalSampleReportCard();
        }
    }

    private function seedLocalSampleReportCard(): void
    {
        $student = Student::query()
            ->with(['educationUnit', 'classroom', 'user'])
            ->where('nis', '202607001')
            ->first();

        if ($student === null || $student->classroom === null || $student->educationUnit === null) {
            return;
        }

        $academicYear = AcademicYear::query()
            ->whereNull('education_unit_id')
            ->where('is_active', true)
            ->first() ?? AcademicYear::query()->orderByDesc('is_active')->first();

        if ($academicYear === null) {
            return;
        }

        $semester = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->where('is_active', true)
            ->first() ?? Semester::query()->where('academic_year_id', $academicYear->id)->first();

        if ($semester === null) {
            return;
        }

        $unit = $student->educationUnit;
        $classroom = $student->classroom;
        $adminUser = User::query()->where('username', 'admin.smp')->first() ?? User::query()->first();
        $teacher = $classroom->homeroomTeacher;

        $sampleSubjects = [
            ['code' => 'SMP-PAI', 'name' => 'Pendidikan Agama Islam dan Budi Pekerti', 'kkm' => 75.0, 'score' => 91.0, 'note' => 'Menunjukkan pemahaman yang sangat baik dalam praktik ibadah dan akhlak mulia sehari-hari.'],
            ['code' => 'SMP-PP', 'name' => 'Pendidikan Pancasila', 'kkm' => 75.0, 'score' => 88.0, 'note' => 'Mampu menerapkan nilai-nilai Pancasila dalam diskusi kelas dan kerja kelompok.'],
            ['code' => 'SMP-BIN', 'name' => 'Bahasa Indonesia', 'kkm' => 75.0, 'score' => 86.0, 'note' => 'Terampil menyusun teks deskripsi dan menyampaikan gagasan secara runtut dan santun.'],
            ['code' => 'SMP-MTK', 'name' => 'Matematika', 'kkm' => 75.0, 'score' => 89.0, 'note' => 'Sangat baik dalam operasi bilangan bulat, aljabar dasar, serta pemecahan masalah kontekstual.'],
            ['code' => 'SMP-IPA', 'name' => 'Ilmu Pengetahuan Alam (IPA)', 'kkm' => 75.0, 'score' => 85.0, 'note' => 'Aktif dalam praktikum pengamatan ilmiah dan mampu menyimpulkan hasil percobaan dengan tepat.'],
        ];

        $template = ReportCardTemplate::query()
            ->where('education_unit_id', $unit->id)
            ->where('is_active', true)
            ->first();

        foreach ($sampleSubjects as $order => $row) {
            $subject = Subject::firstOrCreate(
                [
                    'education_unit_id' => $unit->id,
                    'code' => $row['code'],
                ],
                [
                    'name' => $row['name'],
                    'default_kkm' => $row['kkm'],
                    'is_active' => true,
                ]
            );

            SubjectKkm::firstOrCreate(
                [
                    'subject_id' => $subject->id,
                    'academic_year_id' => $academicYear->id,
                ],
                [
                    'education_unit_id' => $unit->id,
                    'kkm' => $row['kkm'],
                    'notes' => 'KKM Pengujian Rapor',
                ]
            );

            if ($teacher !== null) {
                TeacherAssignment::firstOrCreate(
                    [
                        'teacher_id' => $teacher->id,
                        'classroom_id' => $classroom->id,
                        'subject_id' => $subject->id,
                    ],
                    [
                        'is_homeroom' => $order === 0,
                    ]
                );
            }

            if ($template !== null) {
                ReportCardTemplateSubject::updateOrCreate(
                    [
                        'report_card_template_id' => $template->id,
                        'subject_id' => $subject->id,
                    ],
                    [
                        'sort_order' => $order + 1,
                        'is_included' => true,
                    ]
                );
            }

            Grade::firstOrCreate(
                [
                    'student_id' => $student->id,
                    'subject_id' => $subject->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                ],
                [
                    'education_unit_id' => $unit->id,
                    'classroom_id' => $classroom->id,
                    'teacher_id' => $teacher?->id,
                    'final_score' => $row['score'],
                    'kkm_snapshot' => $row['kkm'],
                    'is_passed' => $row['score'] >= $row['kkm'],
                    'notes' => $row['note'],
                    'created_by' => $adminUser?->id,
                    'updated_by' => $adminUser?->id,
                ]
            );
        }

        // Absensi pengujian bila siswa belum punya catatan absensi di semester aktif
        $hasAttendance = Attendance::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYear->id)
            ->where('semester_id', $semester->id)
            ->exists();

        if (! $hasAttendance) {
            $dates = [
                ['2026-08-03', AttendanceStatus::HADIR->value, null],
                ['2026-08-04', AttendanceStatus::HADIR->value, null],
                ['2026-08-05', AttendanceStatus::HADIR->value, null],
                ['2026-08-06', AttendanceStatus::SAKIT->value, 'Surat keterangan sakit orang tua'],
                ['2026-08-07', AttendanceStatus::HADIR->value, null],
                ['2026-08-10', AttendanceStatus::IZIN->value, 'Acara keluarga'],
                ['2026-08-11', AttendanceStatus::HADIR->value, null],
                ['2026-08-12', AttendanceStatus::HADIR->value, null],
            ];

            foreach ($dates as [$date, $status, $note]) {
                $session = AttendanceSession::firstOrCreate(
                    [
                        'classroom_id' => $classroom->id,
                        'attendance_date' => $date,
                        'session_type' => 'harian',
                    ],
                    [
                        'education_unit_id' => $unit->id,
                        'academic_year_id' => $academicYear->id,
                        'semester_id' => $semester->id,
                        'teacher_id' => $teacher?->id,
                        'created_by' => $adminUser?->id,
                        'updated_by' => $adminUser?->id,
                    ]
                );

                Attendance::create([
                    'attendance_session_id' => $session->id,
                    'student_id' => $student->id,
                    'education_unit_id' => $unit->id,
                    'classroom_id' => $classroom->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                    'teacher_id' => $teacher?->id,
                    'attendance_date' => $date,
                    'status' => $status,
                    'notes' => $note,
                    'recorded_by' => $adminUser?->id,
                    'updated_by' => $adminUser?->id,
                ]);
            }
        }

        // Ekstrakurikuler contoh pengujian
        $pramuka = Extracurricular::query()->where('education_unit_id', $unit->id)->where('name', 'Pramuka')->first();
        $tahfidz = Extracurricular::query()->where('education_unit_id', $unit->id)->where('name', 'Tahfidz & Keagamaan')->first();

        if ($pramuka !== null) {
            StudentExtracurricular::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'extracurricular_id' => $pramuka->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                ],
                [
                    'education_unit_id' => $unit->id,
                    'participation_note' => 'Aktif dalam latihan rutin mingguan dan perkemahan',
                    'predicate' => 'Sangat Baik (A)',
                    'description' => 'Memiliki kedisiplinan dan jiwa kerja sama tim yang sangat baik.',
                    'status' => 'approved',
                    'recorded_by' => $adminUser?->id,
                    'reviewed_by' => $adminUser?->id,
                    'reviewed_at' => now(),
                ]
            );
        }

        if ($tahfidz !== null) {
            StudentExtracurricular::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'extracurricular_id' => $tahfidz->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                ],
                [
                    'education_unit_id' => $unit->id,
                    'participation_note' => 'Mengikuti bimbingan tahfidz setiap pekan',
                    'predicate' => 'Baik (B)',
                    'description' => 'Makhraj dan kelancaran hafalan Juz 30 meningkat secara konsisten.',
                    'status' => 'approved',
                    'recorded_by' => $adminUser?->id,
                    'reviewed_by' => $adminUser?->id,
                    'reviewed_at' => now(),
                ]
            );
        }

        // Buat atau perbarui contoh rapor resmi siswa sampel tanpa label pengujian
        $reportCard = ReportCard::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYear->id)
            ->where('semester_id', $semester->id)
            ->first();

        if ($reportCard === null) {
            $reportCard = ReportCard::create([
                'student_id' => $student->id,
                'education_unit_id' => $unit->id,
                'classroom_id' => $classroom->id,
                'academic_year_id' => $academicYear->id,
                'semester_id' => $semester->id,
                'report_card_template_id' => $template?->id,
                'template_version' => $template?->version_number ?? 1,
                'phase_label' => 'Fase D (Kelas VII)',
                'homeroom_teacher_name' => $teacher?->full_name ?? 'Budi Santoso, S.Pd.',
                'homeroom_notes' => 'Ananda menunjukkan perkembangan akademik yang sangat baik, tekun dalam pembelajaran, dan aktif berpartisipasi dalam kegiatan kelas.',
                'homeroom_recommendation' => 'Pertahankan semangat belajar serta tingkatkan keberanian dalam presentasi di depan kelas pada semester berikutnya.',
                'other_notes' => null,
                'promotion_status' => PromotionDecision::LANJUT_SEMESTER->value,
                'promotion_note' => 'Melanjutkan pembelajaran ke Semester Genap Tahun Akademik 2026/2027',
                'status' => ReportCardStatus::DITERBITKAN->value,
                'completeness_details' => [
                    'grades_complete' => true,
                    'attendance_available' => true,
                    'homeroom_notes_filled' => true,
                    'missing_items' => [],
                ],
                'version' => 1,
                'is_test_data' => false,
                'published_at' => now(),
                'published_by' => $adminUser?->id,
                'created_by' => $adminUser?->id,
                'updated_by' => $adminUser?->id,
            ]);

            $reportCard->published_snapshot = app(ReportCardService::class)->resolveDocumentPayload(
                $student,
                $academicYear,
                $semester,
                $reportCard,
                true
            );
            $reportCard->save();

            ReportCardHistory::create([
                'report_card_id' => $reportCard->id,
                'action' => 'published',
                'previous_status' => ReportCardStatus::SIAP_DITERBITKAN->value,
                'new_status' => ReportCardStatus::DITERBITKAN->value,
                'version_number' => 1,
                'reason' => 'Penerbitan resmi rapor peserta didik.',
                'snapshot_payload' => $reportCard->published_snapshot,
                'changed_by' => $adminUser?->id,
                'created_at' => now(),
            ]);
        } else {
            $reportCard->update([
                'other_notes' => null,
                'is_test_data' => false,
            ]);
            $reportCard->published_snapshot = app(ReportCardService::class)->resolveDocumentPayload(
                $student,
                $academicYear,
                $semester,
                $reportCard,
                true
            );
            $reportCard->save();
        }
    }
}
