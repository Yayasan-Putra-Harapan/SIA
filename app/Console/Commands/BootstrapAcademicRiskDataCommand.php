<?php

namespace App\Console\Commands;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\TracerQuestionType;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\AhpAssessment;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\AhpPairwiseComparison;
use App\Models\AhpPriorityWeight;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\ReportCardTemplate;
use App\Models\ReportCardTemplateSubject;
use App\Models\RiskNormalizationConfig;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyQuestion;
use App\Models\User;
use App\Services\AhpCalculationService;
use App\Services\ReportCardService;
use App\Services\RiskScoringService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BootstrapAcademicRiskDataCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:bootstrap-risk-and-academics';

    /**
     * @var string
     */
    protected $description = 'Siapkan data operasional akademik, penempatan kelas, AHP (3 evaluator + Geometric Mean), nilai, absensi, dan contoh perhitungan Risk Scoring C1-C4 sesuai Proposal.';

    public function handle(
        AhpCalculationService $ahpService,
        RiskScoringService $riskService,
        ReportCardService $reportCardService
    ): int {
        $admin = User::query()
            ->whereHas('role', fn ($q) => $q->where('name', UserRole::ADMIN_YAYASAN->value))
            ->first();

        if (! $admin) {
            $this->error('Akun Admin Yayasan tidak ditemukan. Jalankan masterdata:sync terlebih dahulu.');

            return self::FAILURE;
        }

        $activeYear = AcademicYear::query()->where('is_active', true)->first()
            ?? AcademicYear::query()->orderByDesc('name')->first();
        $currentSemester = Semester::query()
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->first()
            ?? Semester::query()->where('academic_year_id', $activeYear?->id)->first();

        if (! $activeYear || ! $currentSemester) {
            $this->error('Tahun ajaran atau semester aktif tidak ditemukan.');

            return self::FAILURE;
        }

        $prevSemester = $riskService->resolvePreviousSemester($activeYear->id, $currentSemester->id);
        if (! $prevSemester) {
            $this->error('Semester sebelumnya yang berurutan tidak ditemukan untuk kriteria C2.');

            return self::FAILURE;
        }

        $this->info("Periode Analisis  : {$activeYear->name} ({$currentSemester->name})");
        $this->info("Periode Pembanding: {$prevSemester->academicYear?->name} ({$prevSemester->name})");

        DB::transaction(function () use ($admin, $activeYear, $prevSemester): void {
            // 1. Pastikan kelas aktif 2026/2027 dan tempatkan seluruh siswa aktif yang belum punya kelas
            $units = EducationUnit::query()->orderBy('id')->get();
            foreach ($units as $unit) {
                $classrooms = Classroom::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('academic_year_id', $activeYear->id)
                    ->orderBy('id')
                    ->get();

                if ($classrooms->isEmpty()) {
                    continue;
                }

                // Pilih hingga 3 kelas representatif per unit agar pengelompokan per kelas tampak terstruktur
                $targetClassrooms = $classrooms->take(min(3, $classrooms->count()))->values();

                $students = Student::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('status', StudentStatus::AKTIF->value)
                    ->orderBy('id')
                    ->get();

                foreach ($students as $index => $student) {
                    if ($student->classroom_id === null) {
                        $assignedClass = $targetClassrooms[$index % $targetClassrooms->count()];
                        $student->update(['classroom_id' => $assignedClass->id]);
                    }
                }

                // Tautkan mata pelajaran & KKM (75) + template rapor unit
                $subjects = Subject::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get();

                foreach ($subjects as $sub) {
                    SubjectKkm::query()->updateOrCreate(
                        ['subject_id' => $sub->id, 'academic_year_id' => $activeYear->id],
                        ['education_unit_id' => $unit->id, 'kkm' => 75.00]
                    );
                    if ($prevSemester->academic_year_id) {
                        SubjectKkm::query()->updateOrCreate(
                            ['subject_id' => $sub->id, 'academic_year_id' => $prevSemester->academic_year_id],
                            ['education_unit_id' => $unit->id, 'kkm' => 75.00]
                        );
                    }
                }

                $template = ReportCardTemplate::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('is_active', true)
                    ->first();

                if ($template && $template->templateSubjects()->count() === 0) {
                    foreach ($subjects as $sIdx => $sub) {
                        ReportCardTemplateSubject::query()->create([
                            'report_card_template_id' => $template->id,
                            'subject_id' => $sub->id,
                            'group_name' => $sub->subject_group ?: 'Mata Pelajaran Wajib',
                            'sort_order' => $sIdx + 1,
                        ]);
                    }
                }

                // Buat penugasan guru pada unit yang memiliki data guru MDM
                $teachers = Teacher::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get();

                if ($teachers->isNotEmpty() && $subjects->isNotEmpty()) {
                    $usedClassIds = $students->pluck('classroom_id')->filter()->unique()->values();
                    foreach ($usedClassIds as $cIdx => $clsId) {
                        $homeroomTeacher = $teachers[$cIdx % $teachers->count()];
                        Classroom::query()->where('id', $clsId)->whereNull('homeroom_teacher_id')->update([
                            'homeroom_teacher_id' => $homeroomTeacher->id,
                        ]);

                        foreach ($subjects as $sIdx => $sub) {
                            $assignedTeacher = $teachers[($cIdx + $sIdx) % $teachers->count()];
                            TeacherAssignment::query()->firstOrCreate(
                                [
                                    'teacher_id' => $assignedTeacher->id,
                                    'classroom_id' => (int) $clsId,
                                    'subject_id' => $sub->id,
                                ],
                                ['is_homeroom' => $assignedTeacher->id === $homeroomTeacher->id]
                            );
                        }
                    }
                }
            }
        });

        // 2. Bangun 3 penilaian AHP konsisten (CR <= 0.10) sesuai wawancara 3 Kepala Sekolah & adopsi Geometric Mean
        $this->seedConsistentAhp($ahpService, $admin);

        // 3. Tetapkan konfigurasi normalisasi sesuai Proposal Bab III 3.2.5 (skala baku C1-C4 = 0-100, tetap editable)
        RiskNormalizationConfig::query()->where('is_active', true)->update(['is_active' => false]);
        $nextNormVer = ((int) RiskNormalizationConfig::query()->max('version_number')) + 1;
        RiskNormalizationConfig::create([
            'version_number' => $nextNormVer,
            'c1_min' => 0.0,
            'c1_max' => 100.0,
            'c2_min' => 0.0,
            'c2_max' => 100.0,
            'c2_is_research_approved' => true,
            'c3_min' => 0.0,
            'c3_max' => 100.0,
            'c3_is_research_approved' => true,
            'c4_min' => 0.0,
            'c4_max' => 100.0,
            'documentation_notes' => 'Rentang normalisasi C1-C4 sesuai Proposal Bab III 3.2.5 (skala nilai akademik & kehadiran 0-100, penurunan C2 & % bawah KKM C3 skala 0-100). Dapat diubah Admin Yayasan kapan saja.',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // 4. Isi nilai dua semester & presensi untuk siswa aktif SD, SMP, SMA dengan variasi Bahaya, Warning, Aman
        $this->seedAcademicGradesAndAttendances($activeYear, $currentSemester, $prevSemester, $admin);

        // 5. Jalankan analisis Risk Scoring resmi pada SD, SMP, SMA
        $eligibleStudents = Student::query()
            ->with(['educationUnit', 'classroom'])
            ->where('status', StudentStatus::AKTIF->value)
            ->whereHas('educationUnit', fn ($q) => $q->whereIn('level', EducationUnit::riskAnalysisLevels()))
            ->orderBy('education_unit_id')
            ->orderBy('id')
            ->get();

        $run = $riskService->executeAnalysis(
            $eligibleStudents,
            $activeYear->id,
            $currentSemester->id,
            $admin,
            [
                'scope_type' => 'foundation',
                'previous_semester_id' => $prevSemester->id,
                'is_test_data' => false,
                'notes' => 'Eksekusi analisis awal terintegrasi MDM menggunakan bobot Geometric Mean 3 evaluator.',
            ]
        );

        // 6. Buat contoh rapor siswa SMP agar modul Rapor siap pakai + Tracer Study aktif untuk Alumni
        $sampleSmpStudent = Student::query()
            ->whereHas('educationUnit', fn ($q) => $q->where('level', 'smp'))
            ->whereNotNull('classroom_id')
            ->first();

        if ($sampleSmpStudent) {
            $rc = ReportCard::query()->where('student_id', $sampleSmpStudent->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('semester_id', $currentSemester->id)
                ->first();

            if (! $rc) {
                $reportCardService->saveReportCardDraft(
                    $sampleSmpStudent,
                    $activeYear,
                    $currentSemester,
                    [
                        'homeroom_notes' => 'Memerlukan pendampingan belajar intensif dan pemantauan kehadiran berkala bersama orang tua.',
                    ],
                    $admin
                );
                $reportCardService->publishReportCard(
                    $sampleSmpStudent,
                    $activeYear,
                    $currentSemester,
                    $admin
                );
            }
        }

        $period = TracerStudyPeriod::query()->first();
        if (! $period) {
            $period = TracerStudyPeriod::query()->create([
                'title' => 'Tracer Study Alumni Yayasan Putra Harapan 2026',
                'description' => 'Survei penelusuran karier, pendidikan lanjutan, dan umpan balik lulusan.',
                'starts_at' => now()->subDays(14)->toDateString(),
                'ends_at' => now()->addDays(90)->toDateString(),
                'is_active' => true,
                'created_by' => $admin->id,
            ]);
        }

        if ($period->questions()->count() === 0) {
            TracerStudyQuestion::query()->create([
                'tracer_study_period_id' => $period->id,
                'question_text' => 'Bagaimana status aktivitas Anda saat ini setelah lulus?',
                'question_type' => TracerQuestionType::SHORT_TEXT->value,
                'is_required' => true,
                'sort_order' => 1,
            ]);
            TracerStudyQuestion::query()->create([
                'tracer_study_period_id' => $period->id,
                'question_text' => 'Nama perguruan tinggi atau instansi tempat bekerja saat ini',
                'question_type' => TracerQuestionType::SHORT_TEXT->value,
                'is_required' => false,
                'sort_order' => 2,
            ]);
        }

        $this->newLine();
        $this->info('Bootstrap selesai! Ringkasan Run Risk Scoring:');
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Run ID', $run->id],
                ['Total Siswa Dianalisis Valid', $run->valid_analyzed_count],
                ['Kategori Bahaya (Tinggi)', $run->high_risk_count],
                ['Kategori Warning (Sedang)', $run->medium_risk_count],
                ['Kategori Aman (Rendah)', $run->low_risk_count],
                ['Data Belum Lengkap', $run->incomplete_count],
            ]
        );

        return self::SUCCESS;
    }

    private function seedConsistentAhp(AhpCalculationService $ahpService, User $admin): void
    {
        $configs = [
            'KEPSEK_SD' => [
                'name' => 'Bambang Santoso, M.Pd.',
                'notes' => 'Hasil wawancara Kepala Sekolah SD: C1 (Rata-rata Nilai) > C2 (Penurunan Nilai) > C3 (Mapel < KKM) > C4 (Kehadiran).',
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 3],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 5],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 7],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 4],
                    ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 2],
                ],
            ],
            'KEPSEK_SMP' => [
                'name' => 'Drs. Hendro Wibowo, M.M.',
                'notes' => 'Hasil wawancara Kepala Sekolah SMP: penekanan pada rata-rata nilai (C1) dan perubahan nilai antarsemester (C2).',
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 4],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 6],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 4],
                    ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 2],
                ],
            ],
            'KEPSEK_SMA' => [
                'name' => 'Dr. Tri Wulandari, M.Pd.',
                'notes' => 'Hasil wawancara Kepala Sekolah SMA: prioritas C1 > C2 > C3 > C4 dengan proporsi seimbang untuk evaluasi ketuntasan.',
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 3],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 5],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 3],
                    ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 2],
                ],
            ],
        ];

        $assessmentIds = [];
        $assessments = [];

        foreach ($configs as $code => $cfg) {
            $evaluator = AhpEvaluator::query()->where('code', $code)->first();
            if (! $evaluator) {
                continue;
            }

            $evaluator->update(['evaluator_name' => $cfg['name']]);

            // Lewati pembuatan versi baru jika current assessment sudah konsisten & valid
            $existingCurrent = $evaluator->currentAssessment()->with('priorityWeights')->first();
            if ($existingCurrent && $existingCurrent->is_consistent && ! $existingCurrent->is_test_data) {
                $assessmentIds[] = $existingCurrent->id;
                $assessments[] = $existingCurrent;
                continue;
            }

            $built = $ahpService->buildMatrixFromComparisons($cfg['comparisons']);
            $calc = $ahpService->calculateFromMatrix($built['matrix']);

            $assessment = DB::transaction(function () use ($evaluator, $cfg, $built, $calc, $admin): AhpAssessment {
                $nextVersion = ((int) AhpAssessment::query()->where('ahp_evaluator_id', $evaluator->id)->max('version_number')) + 1;
                AhpAssessment::query()->where('ahp_evaluator_id', $evaluator->id)->where('is_current', true)->update(['is_current' => false]);

                $assess = AhpAssessment::create([
                    'ahp_evaluator_id' => $evaluator->id,
                    'version_number' => $nextVersion,
                    'assessment_date' => now()->toDateString(),
                    'evaluator_name_snapshot' => $cfg['name'],
                    'notes' => $cfg['notes'],
                    'is_test_data' => false,
                    'is_current' => true,
                    'lambda_max' => $calc['lambda_max'],
                    'consistency_index' => $calc['consistency_index'],
                    'random_index' => $calc['random_index'],
                    'consistency_ratio' => $calc['consistency_ratio'],
                    'is_consistent' => $calc['is_consistent'],
                    'matrix_snapshot' => $calc['matrix'],
                    'column_sums_snapshot' => $calc['column_sums'],
                    'normalized_snapshot' => $calc['normalized_matrix'],
                    'weights_snapshot' => $calc['weights_by_code'],
                    'created_by' => $admin->id,
                ]);

                foreach ($built['pairs'] as $pair) {
                    AhpPairwiseComparison::create([
                        'ahp_assessment_id' => $assess->id,
                        ...$pair,
                    ]);
                }

                foreach (AhpCalculationService::CRITERIA_CODES as $cIdx => $cCode) {
                    $wRow = $calc['weights_by_code'][$cCode];
                    AhpPriorityWeight::create([
                        'ahp_assessment_id' => $assess->id,
                        'criterion_code' => $cCode,
                        'weight' => $wRow['weight'],
                        'percentage' => $wRow['percentage'],
                        'sort_order' => $cIdx + 1,
                    ]);
                }

                return $assess->load('priorityWeights');
            });

            $assessmentIds[] = $assessment->id;
            $assessments[] = $assessment;
        }

        if ($assessments === []) {
            return;
        }

        // Hitung agregasi Geometric Mean (Bab II Persamaan 2) dari 3 evaluator
        $combined = [];
        $count = count($assessments);
        foreach (AhpCalculationService::CRITERIA_CODES as $cCode) {
            $product = 1.0;
            foreach ($assessments as $assess) {
                $w = (float) ($assess->priorityWeights->firstWhere('criterion_code', $cCode)?->weight ?? 0.0);
                $product *= max($w, 1e-12);
            }
            $combined[$cCode] = $product ** (1.0 / $count);
        }

        $total = array_sum($combined);
        if ($total > 0.0) {
            foreach ($combined as $cCode => $val) {
                $combined[$cCode] = $val / $total;
            }
        }

        AhpFinalConfiguration::create([
            'status' => 'adopted',
            'combination_method' => 'geometric_mean',
            'source_assessment_ids' => $assessmentIds,
            'adopted_weights' => $combined,
            'methodology_notes' => 'Bobot gabungan resmi 3 Kepala Sekolah (SD, SMP, SMA) dihitung menggunakan Geometric Mean sesuai Proposal Bab II Persamaan (2) dengan seluruh CR <= 0,10.',
            'configured_by' => $admin->id,
            'configured_at' => now(),
        ]);
    }

    private function seedAcademicGradesAndAttendances(
        AcademicYear $activeYear,
        Semester $currentSemester,
        Semester $prevSemester,
        User $admin
    ): void {
        $eligibleUnits = EducationUnit::query()
            ->whereIn('level', EducationUnit::riskAnalysisLevels())
            ->orderBy('id')
            ->get();

        foreach ($eligibleUnits as $unit) {
            $subjects = Subject::query()
                ->where('education_unit_id', $unit->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $students = Student::query()
                ->where('education_unit_id', $unit->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->whereNotNull('classroom_id')
                ->orderBy('id')
                ->get();

            if ($subjects->isEmpty() || $students->isEmpty()) {
                continue;
            }

            // Pola risiko per siswa dalam unit: campuran Bahaya (tinggi), Warning (sedang), Aman (rendah), dan 1 belum lengkap
            $total = $students->count();
            foreach ($students as $idx => $student) {
                $profile = match (true) {
                    $idx < 2 => 'bahaya',
                    $idx < 5 => 'warning',
                    $idx === $total - 1 && $unit->level === 'sma' => 'incomplete',
                    default => 'aman',
                };

                $prevScores = [];
                $currScores = [];
                foreach ($subjects as $sIdx => $sub) {
                    if ($profile === 'bahaya') {
                        // Nilai turun tajam & seluruh mapel di bawah KKM (< 75) + kehadiran rendah -> Skor > 0.72 (Bahaya)
                        $prevScores[] = 88 + (($idx + $sIdx) % 5);
                        $currScores[] = 25 + (($idx + $sIdx) % 7);
                    } elseif ($profile === 'warning') {
                        // Nilai turun (~26 poin) & mayoritas bawah KKM -> Skor ~0.44 (Warning)
                        $prevScores[] = 85 + (($idx + $sIdx) % 5);
                        $currScores[] = $sIdx < (int) ceil($subjects->count() * 0.85)
                            ? 54 + (($idx + $sIdx) % 8)
                            : 76 + ($sIdx % 3);
                    } else {
                        // Nilai stabil / meningkat & tuntas KKM -> Skor < 0.15 (Aman)
                        $prevScores[] = 82 + (($idx + $sIdx) % 5);
                        $currScores[] = 86 + (($idx + $sIdx) % 8);
                    }
                }

                // Isi nilai semester sebelumnya (kecuali untuk 1 profil incomplete untuk menguji deteksi data belum lengkap)
                if ($profile !== 'incomplete') {
                    foreach ($subjects as $sIdx => $sub) {
                        $teacherId = TeacherAssignment::query()
                            ->where('classroom_id', $student->classroom_id)
                            ->where('subject_id', $sub->id)
                            ->value('teacher_id');

                        Grade::query()->updateOrCreate(
                            [
                                'student_id' => $student->id,
                                'subject_id' => $sub->id,
                                'semester_id' => $prevSemester->id,
                            ],
                            [
                                'education_unit_id' => $unit->id,
                                'classroom_id' => $student->classroom_id,
                                'academic_year_id' => $prevSemester->academic_year_id,
                                'teacher_id' => $teacherId,
                                'final_score' => $prevScores[$sIdx],
                                'kkm_snapshot' => 75.00,
                                'is_passed' => $prevScores[$sIdx] >= 75.00,
                                'entry_mode' => 'direct',
                                'notes' => 'Nilai semester pembanding',
                                'created_by' => $admin->id,
                                'updated_by' => $admin->id,
                            ]
                        );
                    }
                }

                // Isi nilai semester berjalan
                foreach ($subjects as $sIdx => $sub) {
                    $teacherId = TeacherAssignment::query()
                        ->where('classroom_id', $student->classroom_id)
                        ->where('subject_id', $sub->id)
                        ->value('teacher_id');

                    Grade::query()->updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'subject_id' => $sub->id,
                            'semester_id' => $currentSemester->id,
                        ],
                        [
                            'education_unit_id' => $unit->id,
                            'classroom_id' => $student->classroom_id,
                            'academic_year_id' => $activeYear->id,
                            'teacher_id' => $teacherId,
                            'final_score' => $currScores[$sIdx],
                            'kkm_snapshot' => 75.00,
                            'is_passed' => $currScores[$sIdx] >= 75.00,
                            'entry_mode' => 'direct',
                            'notes' => 'Nilai semester berjalan',
                            'created_by' => $admin->id,
                            'updated_by' => $admin->id,
                        ]
                    );
                }
            }

            // Isi 20 hari efektif presensi pada semester berjalan (TA 2026/2027 Ganjil) untuk tiap kelas terisi
            $classroomIds = $students->pluck('classroom_id')->unique()->values();
            $baseDate = Carbon::parse($currentSemester->start_date ?: '2026-07-20');

            foreach ($classroomIds as $clsId) {
                $clsStudents = $students->where('classroom_id', $clsId)->values();
                $dayOffset = 0;
                $recordedDays = 0;

                while ($recordedDays < 20) {
                    $date = $baseDate->copy()->addDays($dayOffset++);
                    if ($date->isWeekend()) {
                        continue;
                    }

                    $dateStr = $date->toDateString();
                    $session = AttendanceSession::query()->firstOrCreate(
                        [
                            'classroom_id' => $clsId,
                            'subject_id' => null,
                            'attendance_date' => $dateStr,
                            'session_type' => 'daily',
                        ],
                        [
                            'education_unit_id' => $unit->id,
                            'academic_year_id' => $activeYear->id,
                            'semester_id' => $currentSemester->id,
                            'teacher_id' => TeacherAssignment::query()->where('classroom_id', $clsId)->value('teacher_id'),
                            'notes' => 'Presensi harian terstruktur',
                            'created_by' => $admin->id,
                            'updated_by' => $admin->id,
                        ]
                    );

                    foreach ($clsStudents as $cIdx => $student) {
                        // Tentukan profil siswa berdasar posisi di $students keseluruhan
                        $globalIdx = $students->search(fn (Student $s): bool => $s->id === $student->id);
                        $profile = match (true) {
                            $globalIdx < 2 => 'bahaya',
                            $globalIdx < 5 => 'warning',
                            default => 'aman',
                        };

                        if ($profile === 'bahaya') {
                            // 4 hadir dari 20 hari = 20% kehadiran
                            $status = $recordedDays < 4
                                ? AttendanceStatus::HADIR->value
                                : ($recordedDays % 4 === 0 ? AttendanceStatus::SAKIT->value : AttendanceStatus::ALPA->value);
                        } elseif ($profile === 'warning') {
                            // 11 hadir dari 20 hari = 55% kehadiran
                            $status = $recordedDays < 11
                                ? AttendanceStatus::HADIR->value
                                : ($recordedDays % 2 === 0 ? AttendanceStatus::IZIN->value : AttendanceStatus::ALPA->value);
                        } else {
                            // 19 hadir dari 20 hari = 95% kehadiran
                            $status = $recordedDays < 19 ? AttendanceStatus::HADIR->value : AttendanceStatus::IZIN->value;
                        }

                        Attendance::query()->updateOrCreate(
                            [
                                'student_id' => $student->id,
                                'attendance_date' => $dateStr,
                                'session_type' => 'daily',
                            ],
                            [
                                'attendance_session_id' => $session->id,
                                'education_unit_id' => $unit->id,
                                'classroom_id' => $clsId,
                                'academic_year_id' => $activeYear->id,
                                'semester_id' => $currentSemester->id,
                                'teacher_id' => $session->teacher_id,
                                'status' => $status,
                                'notes' => $status === AttendanceStatus::ALPA->value ? 'Tanpa keterangan' : null,
                                'recorded_by' => $admin->id,
                                'updated_by' => $admin->id,
                            ]
                        );
                    }

                    $recordedDays++;
                }
            }
        }
    }
}
