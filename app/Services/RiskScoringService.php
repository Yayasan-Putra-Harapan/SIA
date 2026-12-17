<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\RiskAnalysisRun;
use App\Models\RiskNormalizationConfig;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RiskScoringService
{
    public function __construct(
        private readonly AcademicGradeService $gradeService,
        private readonly AcademicAttendanceService $attendanceService,
        private readonly AhpWeightResolverService $weightResolverService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public static function classifyRisk(float $score): string
    {
        // Batas kontinu tanpa celah interval untuk 0.0000-0.3333 | 0.3334-0.6667 | 0.6668-1.0000
        if ($score <= 0.33335) {
            return 'rendah';
        }

        if ($score <= 0.66675) {
            return 'sedang';
        }

        return 'tinggi';
    }

    public static function normalizeInverse(float $value, float $min, float $max): float
    {
        if ($max <= $min) {
            return 0.0;
        }

        $normalized = ($max - $value) / ($max - $min);

        return max(0.0, min(1.0, $normalized));
    }

    public static function normalizePositive(float $value, float $min, float $max): float
    {
        if ($max <= $min) {
            return 0.0;
        }

        $normalized = ($value - $min) / ($max - $min);

        return max(0.0, min(1.0, $normalized));
    }

    /**
     * Hasilkan rekomendasi tindakan preventif yang rapi dan terarah sesuai status dan faktor pemicu dominan.
     *
     * @return array{priority: string, summary: string, steps: list<string>}
     */
    public static function buildPreventiveAction(
        string $category,
        ?string $topDriverCode,
        ?float $c1,
        ?float $c2,
        ?float $c3,
        ?float $c4
    ): array {
        if ($category === 'tinggi') {
            $summary = match ($topDriverCode) {
                'C3' => 'Program remedial terjadwal pada mapel di bawah KKM & pendampingan wali kelas.',
                'C2' => 'Evaluasi penurunan nilai drastis & sesi coaching belajar terarah bersama guru.',
                'C4' => 'Pemanggilan/komunikasi orang tua terkait ketidakhadiran & pemantauan absensi harian.',
                default => 'Pendampingan belajar intensif lintas mapel & koordinasi wali kelas dengan orang tua.',
            };

            $steps = [
                $c3 !== null && $c3 > 0
                    ? sprintf('Jadwalkan klinik/remedial terstruktur pada %.0f%% mata pelajaran yang masih di bawah KKM.', $c3)
                    : 'Petakan mata pelajaran prioritas bersama guru pengampu untuk penguatan materi.',
                $c2 !== null && $c2 > 0
                    ? sprintf('Tinjau penyebab penurunan nilai sebesar %.1f poin bersama siswa dan wali kelas.', $c2)
                    : 'Susun target peningkatan bertahap nilai harian dan tugas terstruktur.',
                $c4 !== null && $c4 < 85
                    ? sprintf('Libatkan orang tua/wali untuk menindaklanjuti tingkat kehadiran (%.1f%%).', $c4)
                    : 'Lakukan evaluasi perkembangan berkala setiap 2 minggu dengan orang tua/wali.',
            ];

            return [
                'priority' => 'Prioritas Tinggi (Preventif Segera)',
                'summary' => $summary,
                'steps' => $steps,
            ];
        }

        if ($category === 'sedang') {
            $summary = match ($topDriverCode) {
                'C3' => 'Latihan tambahan pada mata pelajaran yang belum tuntas agar tidak berlanjut.',
                'C2' => 'Pemantauan tren belajar siswa & konsultasi ringan agar nilai kembali naik.',
                'C4' => 'Konfirmasi kendala kehadiran siswa secara berkala ke orang tua/wali.',
                default => 'Pembinaan belajar terarah & evaluasi tugas mingguan untuk menaikkan capaian nilai.',
            };

            $steps = [
                $c1 !== null
                    ? sprintf('Dorong peningkatan rata-rata nilai (saat ini %.1f) lewat latihan soal terarah.', $c1)
                    : 'Berikan pendampingan tugas mingguan oleh guru mapel.',
                'Jadwalkan sesi evaluasi singkat bersama wali kelas sebelum penilaian akhir semester.',
            ];

            return [
                'priority' => 'Preventif Terarah',
                'summary' => $summary,
                'steps' => $steps,
            ];
        }

        return [
            'priority' => 'Pemantauan Rutin',
            'summary' => 'Pertahankan konsistensi belajar, nilai di atas KKM, dan kedisiplinan kehadiran.',
            'steps' => [
                'Berikan apresiasi berkala dan dorong keterlibatan dalam pengayaan atau ekstrakurikuler.',
                'Pertahankan kehadiran dan ritme belajar yang sudah stabil.',
            ],
        ];
    }

    /**
     * Kelompokkan siswa berisiko (Bahaya/Tinggi & Warning/Sedang) secara otomatis per kelas.
     *
     * @param  Collection<int, StudentRiskAssessment>  $assessments
     * @return list<array<string, mixed>>
     */
    public function groupAlertsByClassroom(Collection $assessments): array
    {
        return $assessments
            ->groupBy(fn (StudentRiskAssessment $row): string => $row->classroom_id !== null
                ? 'cls_' . $row->classroom_id
                : 'unit_' . $row->education_unit_id . '_none')
            ->map(function (Collection $rows): array {
                $first = $rows->first();
                $completed = $rows->where('analysis_status', 'completed');

                $mapStudent = static function (StudentRiskAssessment $r): array {
                    $c1 = $r->c1_value !== null ? (float) $r->c1_value : null;
                    $c2 = $r->c2_value !== null ? (float) $r->c2_value : null;
                    $c3 = $r->c3_value !== null ? (float) $r->c3_value : null;
                    $c4 = $r->c4_value !== null ? (float) $r->c4_value : null;

                    if ($r->analysis_status === 'data_incomplete') {
                        $notes = is_array($r->missing_notes) ? array_filter($r->missing_notes) : [];
                        $reasonText = $notes !== []
                            ? 'Data belum lengkap: ' . implode('; ', $notes)
                            : 'Data nilai atau kehadiran semester belum lengkap untuk dianalisis.';
                        $preventiveAction = [
                            'priority' => 'Lengkapi Data',
                            'summary' => 'Lengkapi input nilai semester atau catatan presensi siswa agar evaluasi terbaca utuh.',
                            'steps' => [
                                'Periksa kelengkapan nilai akhir seluruh mata pelajaran kelas.',
                                'Pastikan data presensi semester berjalan telah tercatat.',
                            ],
                        ];
                    } else {
                        $c1Text = $c1 !== null ? 'Rata-rata nilai ' . number_format($c1, 1) : 'Rata-rata -';
                        $c2Text = $c2 !== null
                            ? ($c2 > 0 ? 'turun ' . number_format($c2, 1) . ' poin dari semester lalu' : 'nilai stabil/tidak turun (0 poin)')
                            : 'penurunan -';
                        $c3Text = $c3 !== null ? number_format($c3, 0) . '% mapel di bawah KKM' : 'mapel di bawah KKM -';
                        $c4Text = $c4 !== null ? 'presensi ' . number_format($c4, 1) . '%' : 'presensi -';

                        $drivers = [
                            'C1' => $r->contrib_c1 !== null ? (float) $r->contrib_c1 : 0.0,
                            'C2' => $r->contrib_c2 !== null ? (float) $r->contrib_c2 : 0.0,
                            'C3' => $r->contrib_c3 !== null ? (float) $r->contrib_c3 : 0.0,
                            'C4' => $r->contrib_c4 !== null ? (float) $r->contrib_c4 : 0.0,
                        ];
                        $driverLabels = [
                            'C1' => 'Rata-rata Nilai (C1)',
                            'C2' => 'Penurunan Nilai (C2)',
                            'C3' => 'Mapel di Bawah KKM (C3)',
                            'C4' => 'Presensi/Kehadiran (C4)',
                        ];
                        $positiveDrivers = array_filter($drivers, static fn (float $v): bool => $v > 0);
                        arsort($positiveDrivers);
                        $topDriverCode = array_key_first($positiveDrivers);
                        $topDriver = $topDriverCode !== null ? $driverLabels[$topDriverCode] : null;

                        $driverSuffix = $r->risk_category === 'rendah'
                            ? ' Capaian akademik dan kehadiran terjaga baik.'
                            : ($topDriver !== null ? " Faktor utama: {$topDriver}." : '');

                        $reasonText = "{$c1Text}, {$c2Text}, {$c3Text}, {$c4Text}.{$driverSuffix}";
                        $preventiveAction = self::buildPreventiveAction((string) $r->risk_category, $topDriverCode, $c1, $c2, $c3, $c4);
                    }

                    return [
                        'assessment_id' => $r->id,
                        'student_id' => $r->student_id,
                        'nis' => $r->student?->nis ?? '-',
                        'full_name' => $r->student?->full_name ?? '-',
                        'classroom_name' => $r->classroom?->name ?? 'Belum Masuk Kelas',
                        'unit_code' => $r->educationUnit?->code ?? '-',
                        'analysis_status' => $r->analysis_status,
                        'risk_score' => $r->risk_score !== null ? (float) $r->risk_score : null,
                        'risk_category' => $r->risk_category,
                        'c1_value' => $c1,
                        'c2_value' => $c2,
                        'c3_value' => $c3,
                        'c4_value' => $c4,
                        'n1_value' => $r->n1_value !== null ? (float) $r->n1_value : null,
                        'n2_value' => $r->n2_value !== null ? (float) $r->n2_value : null,
                        'n3_value' => $r->n3_value !== null ? (float) $r->n3_value : null,
                        'n4_value' => $r->n4_value !== null ? (float) $r->n4_value : null,
                        'w1_value' => (float) $r->w1_value,
                        'w2_value' => (float) $r->w2_value,
                        'w3_value' => (float) $r->w3_value,
                        'w4_value' => (float) $r->w4_value,
                        'contrib_c1' => $r->contrib_c1 !== null ? (float) $r->contrib_c1 : null,
                        'contrib_c2' => $r->contrib_c2 !== null ? (float) $r->contrib_c2 : null,
                        'contrib_c3' => $r->contrib_c3 !== null ? (float) $r->contrib_c3 : null,
                        'contrib_c4' => $r->contrib_c4 !== null ? (float) $r->contrib_c4 : null,
                        'normalization_bounds' => $r->run?->normalization_snapshot,
                        'explanation' => $r->explanation,
                        'reason_text' => $reasonText,
                        'preventive_action' => $preventiveAction,
                    ];
                };

                $dangerStudents = $completed
                    ->where('risk_category', 'tinggi')
                    ->sortByDesc('risk_score')
                    ->values()
                    ->map($mapStudent)
                    ->all();

                $warningStudents = $completed
                    ->where('risk_category', 'sedang')
                    ->sortByDesc('risk_score')
                    ->values()
                    ->map($mapStudent)
                    ->all();

                $safeStudents = $completed
                    ->where('risk_category', 'rendah')
                    ->sortByDesc('risk_score')
                    ->values()
                    ->map($mapStudent)
                    ->all();

                $incompleteStudents = $rows
                    ->where('analysis_status', 'data_incomplete')
                    ->values()
                    ->map($mapStudent)
                    ->all();

                $allStudents = array_merge($dangerStudents, $warningStudents, $safeStudents, $incompleteStudents);

                $safeCount = count($safeStudents);
                $incompleteCount = count($incompleteStudents);

                return [
                    'classroom_id' => $first?->classroom_id,
                    'classroom_name' => $first?->classroom?->name ?? 'Belum Masuk Kelas',
                    'unit_code' => $first?->educationUnit?->code ?? '-',
                    'unit_name' => $first?->educationUnit?->name ?? '-',
                    'danger_students' => $dangerStudents,
                    'warning_students' => $warningStudents,
                    'safe_students' => $safeStudents,
                    'incomplete_students' => $incompleteStudents,
                    'all_students' => $allStudents,
                    'danger_count' => count($dangerStudents),
                    'warning_count' => count($warningStudents),
                    'safe_count' => $safeCount,
                    'incomplete_count' => $incompleteCount,
                    'total_analyzed' => $completed->count(),
                    'total_students' => count($allStudents),
                ];
            })
            ->sort(function (array $a, array $b): int {
                if ($a['danger_count'] !== $b['danger_count']) {
                    return $b['danger_count'] <=> $a['danger_count'];
                }
                if ($a['warning_count'] !== $b['warning_count']) {
                    return $b['warning_count'] <=> $a['warning_count'];
                }

                return strcmp($a['unit_code'] . ' ' . $a['classroom_name'], $b['unit_code'] . ' ' . $b['classroom_name']);
            })
            ->values()
            ->all();
    }

    public function resolveActiveNormalizationConfig(): RiskNormalizationConfig
    {
        $config = RiskNormalizationConfig::query()->where('is_active', true)->latest('version_number')->first();

        if ($config === null) {
            $config = RiskNormalizationConfig::create([
                'version_number' => 1,
                'c1_min' => 0.0,
                'c1_max' => 100.0,
                'c2_min' => 0.0,
                'c2_max' => 20.0,
                'c2_is_research_approved' => false,
                'c3_min' => 0.0,
                'c3_max' => 100.0,
                'c3_is_research_approved' => false,
                'c4_min' => 0.0,
                'c4_max' => 100.0,
                'documentation_notes' => 'Konfigurasi awal otomatis; rentang C2 dan C3 menunggu pengesahan metodologi penelitian.',
                'is_active' => true,
            ]);
        }

        return $config;
    }

    /**
     * Tentukan semester berurutan tepat sebelum semester yang dianalisis.
     */
    public function resolvePreviousSemester(int $academicYearId, int $semesterId, ?int $educationUnitId = null): ?Semester
    {
        if ($this->mdmRepository->isLiveMode()) {
            $currentSemester = $this->mdmRepository->findSemester($semesterId);
            if ($currentSemester === null || (int) $currentSemester->academic_year_id !== $academicYearId) {
                return null;
            }

            if ($currentSemester->type === 'genap') {
                return $this->mdmRepository->semesters()
                    ->first(fn (Semester $s): bool => (int) $s->academic_year_id === $academicYearId && $s->type === 'ganjil');
            }

            $currentYear = $this->mdmRepository->findAcademicYear($academicYearId);
            if ($currentYear === null) {
                return null;
            }

            $previousYear = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => (int) $y->id !== (int) $currentYear->id && (string) $y->name < (string) $currentYear->name)
                ->sortByDesc('name')
                ->first();

            if ($previousYear === null) {
                return null;
            }

            return $this->mdmRepository->semesters()
                ->first(fn (Semester $s): bool => (int) $s->academic_year_id === (int) $previousYear->id && $s->type === 'genap')
                ?? $this->mdmRepository->semesters()
                    ->where('academic_year_id', (int) $previousYear->id)
                    ->sortByDesc('id')
                    ->first();
        }

        $currentSemester = Semester::with('academicYear')->find($semesterId);
        if ($currentSemester === null || (int) $currentSemester->academic_year_id !== $academicYearId) {
            return null;
        }

        if ($currentSemester->type === 'genap') {
            return Semester::query()
                ->where('academic_year_id', $academicYearId)
                ->where('type', 'ganjil')
                ->first();
        }

        $currentYear = $currentSemester->academicYear;
        if ($currentYear === null) {
            return null;
        }

        $previousYear = AcademicYear::query()
            ->where('id', '!=', $currentYear->id)
            ->where(function ($q) use ($currentYear): void {
                if ($currentYear->start_date !== null) {
                    $q->where('start_date', '<', $currentYear->start_date)
                        ->orWhere('name', '<', $currentYear->name);
                } else {
                    $q->where('name', '<', $currentYear->name);
                }
            })
            ->when(
                $educationUnitId !== null,
                fn ($q) => $q->where(function ($sub) use ($educationUnitId): void {
                    $sub->where('education_unit_id', $educationUnitId)->orWhereNull('education_unit_id');
                })
            )
            ->orderByDesc('start_date')
            ->orderByDesc('name')
            ->first();

        if ($previousYear === null) {
            return null;
        }

        return Semester::query()
            ->where('academic_year_id', $previousYear->id)
            ->where('type', 'genap')
            ->first()
            ?? Semester::query()->where('academic_year_id', $previousYear->id)->orderByDesc('id')->first();
    }

    /**
     * Eksekusi analisis Risk Scoring untuk sekumpulan siswa aktif jenjang SD/SMP/SMA.
     *
     * @param  Collection<int, Student>  $students
     * @param  array<string, mixed>  $context
     */
    public function executeAnalysis(
        Collection $students,
        int $academicYearId,
        int $semesterId,
        User $actor,
        array $context = []
    ): RiskAnalysisRun {
        $ahpStatus = $this->weightResolverService->getStatusForRiskScoring();
        if (! $ahpStatus['ready']) {
            throw new DomainException((string) $ahpStatus['message']);
        }

        $weights = $ahpStatus['weights'];
        $ahpConfig = $ahpStatus['configuration'];
        $normConfig = $this->resolveActiveNormalizationConfig();

        $eligibleStudents = $students->filter(function (Student $student): bool {
            $student->loadMissing('educationUnit');

            return $student->status === StudentStatus::AKTIF->value
                && $student->educationUnit !== null
                && EducationUnit::levelSupportsRiskAnalysis($student->educationUnit->level);
        })->values();

        if ($eligibleStudents->isEmpty()) {
            throw new DomainException('Tidak ada siswa aktif pada jenjang SD, SMP, atau SMA yang memenuhi syarat untuk dianalisis.');
        }

        $unitIdForPrev = $context['education_unit_id'] ?? $eligibleStudents->first()?->education_unit_id;
        $previousSemester = ! empty($context['previous_semester_id'])
            ? ($this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->findSemester((int) $context['previous_semester_id'])
                : Semester::query()->find((int) $context['previous_semester_id']))
            : $this->resolvePreviousSemester($academicYearId, $semesterId, $unitIdForPrev);

        return DB::transaction(function () use (
            $eligibleStudents,
            $academicYearId,
            $semesterId,
            $previousSemester,
            $actor,
            $context,
            $ahpConfig,
            $weights,
            $normConfig
        ): RiskAnalysisRun {
            $run = RiskAnalysisRun::create([
                'scope_type' => $context['scope_type'] ?? 'unit',
                'education_unit_id' => $context['education_unit_id'] ?? null,
                'classroom_id' => $context['classroom_id'] ?? null,
                'student_id' => $context['student_id'] ?? null,
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
                'previous_semester_id' => $previousSemester?->id,
                'ahp_final_configuration_id' => $ahpConfig->id,
                'risk_normalization_config_id' => $normConfig->id,
                'ahp_weights_snapshot' => $weights,
                'normalization_snapshot' => [
                    'version_number' => $normConfig->version_number,
                    'c1_min' => $normConfig->c1_min,
                    'c1_max' => $normConfig->c1_max,
                    'c2_min' => $normConfig->c2_min,
                    'c2_max' => $normConfig->c2_max,
                    'c2_is_research_approved' => $normConfig->c2_is_research_approved,
                    'c3_min' => $normConfig->c3_min,
                    'c3_max' => $normConfig->c3_max,
                    'c3_is_research_approved' => $normConfig->c3_is_research_approved,
                    'c4_min' => $normConfig->c4_min,
                    'c4_max' => $normConfig->c4_max,
                ],
                'total_targeted' => $eligibleStudents->count(),
                'is_test_data' => (bool) ($context['is_test_data'] ?? false),
                'analyzed_by' => $actor->id,
                'analyzed_at' => now(),
            ]);

            $completed = 0;
            $incomplete = 0;

            foreach ($eligibleStudents as $student) {
                $assessment = $this->evaluateStudent(
                    $run,
                    $student,
                    $academicYearId,
                    $semesterId,
                    $previousSemester,
                    $weights,
                    $normConfig,
                    $actor,
                    (bool) ($context['is_test_data'] ?? false)
                );

                if ($assessment->analysis_status === 'completed') {
                    $completed++;
                } else {
                    $incomplete++;
                }
            }

            $run->update([
                'completed_count' => $completed,
                'incomplete_count' => $incomplete,
            ]);

            return $run->fresh(['assessments']);
        });
    }

    /**
     * Evaluasi satu siswa dan simpan sebagai versi baru tanpa menimpa riwayat lama.
     *
     * @param  array<string, float>  $weights
     */
    private function evaluateStudent(
        RiskAnalysisRun $run,
        Student $student,
        int $academicYearId,
        int $semesterId,
        ?Semester $previousSemester,
        array $weights,
        RiskNormalizationConfig $normConfig,
        User $actor,
        bool $isTestData
    ): StudentRiskAssessment {
        $nextVersion = ((int) StudentRiskAssessment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester_id', $semesterId)
            ->max('version_number')) + 1;

        StudentRiskAssessment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester_id', $semesterId)
            ->where('is_current', true)
            ->update(['is_current' => false]);

        $missingCriteria = [];
        $missingNotes = [];

        $currentGrades = $this->gradeService->calculateStudentSemesterSummary($student, $academicYearId, $semesterId);
        $currentGradesCollection = $currentGrades['grades'];
        $gradedCount = (int) $currentGrades['graded_count'];

        // C1: Rata-rata nilai presisi penuh tanpa pembulatan dini
        $c1Raw = $gradedCount > 0
            ? (float) $currentGradesCollection->sum('final_score') / $gradedCount
            : null;

        if ($c1Raw === null) {
            $missingCriteria[] = 'C1';
            $missingNotes[] = 'Data nilai akademik semester berjalan belum tersedia.';
        }

        // C3: Persentase mata pelajaran di bawah KKM (final_score < kkm_snapshot; sama dengan KKM = tuntas)
        $c3Raw = null;
        if ($gradedCount === 0 || ! $currentGrades['is_complete']) {
            $missingCriteria[] = 'C3';
            $missingNotes[] = $gradedCount === 0
                ? 'Nilai dan KKM mata pelajaran semester berjalan belum diinput.'
                : "Nilai mata pelajaran semester berjalan belum lengkap ({$gradedCount}/{$currentGrades['expected_subjects_count']} mapel).";
        } else {
            $belowKkmCount = $currentGradesCollection->filter(
                fn (Grade $g): bool => (float) $g->final_score < (float) $g->kkm_snapshot
            )->count();
            $c3Raw = ($belowKkmCount / $gradedCount) * 100.0;
        }

        // C2: Penurunan rata-rata nilai dari semester sebelumnya yang berurutan
        $c2Raw = null;
        if ($previousSemester === null) {
            $missingCriteria[] = 'C2';
            $missingNotes[] = 'Semester sebelumnya yang berurutan tidak tersedia untuk menghitung penurunan nilai.';
        } else {
            $prevGrades = $this->gradeService->calculateStudentSemesterSummary(
                $student,
                $previousSemester->academic_year_id,
                $previousSemester->id
            );

            if ($prevGrades['graded_count'] === 0 || ! $prevGrades['is_complete'] || $c1Raw === null || ! $currentGrades['is_complete']) {
                $missingCriteria[] = 'C2';
                $missingNotes[] = 'Data nilai semester sebelumnya atau semester berjalan belum lengkap sehingga penurunan nilai belum dapat dihitung.';
            } else {
                $prevAvgRaw = (float) $prevGrades['grades']->sum('final_score') / (int) $prevGrades['graded_count'];
                $c2Raw = $c1Raw < $prevAvgRaw ? ($prevAvgRaw - $c1Raw) : 0.0;
            }
        }

        // C4: Persentase kehadiran pada semester berjalan
        $attendanceSummary = $this->attendanceService->calculateStudentSemesterSummary($student, $academicYearId, $semesterId);
        $c4Raw = null;
        if (! $attendanceSummary['has_data'] || $attendanceSummary['valid_days_count'] === 0) {
            $missingCriteria[] = 'C4';
            $missingNotes[] = 'Catatan absensi valid pada semester berjalan belum tersedia.';
        } else {
            $c4Raw = ((int) $attendanceSummary['hadir_count'] / (int) $attendanceSummary['valid_days_count']) * 100.0;
        }

        $w1 = (float) ($weights['C1'] ?? 0.0);
        $w2 = (float) ($weights['C2'] ?? 0.0);
        $w3 = (float) ($weights['C3'] ?? 0.0);
        $w4 = (float) ($weights['C4'] ?? 0.0);

        if ($missingCriteria !== []) {
            return StudentRiskAssessment::create([
                'risk_analysis_run_id' => $run->id,
                'student_id' => $student->id,
                'education_unit_id' => $student->education_unit_id,
                'classroom_id' => $student->classroom_id,
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
                'previous_semester_id' => $previousSemester?->id,
                'version_number' => $nextVersion,
                'is_current' => true,
                'analysis_status' => 'data_incomplete',
                'missing_criteria' => array_values(array_unique($missingCriteria)),
                'missing_notes' => $missingNotes,
                'c1_value' => $c1Raw,
                'c2_value' => $c2Raw,
                'c3_value' => $c3Raw,
                'c4_value' => $c4Raw,
                'w1_value' => $w1,
                'w2_value' => $w2,
                'w3_value' => $w3,
                'w4_value' => $w4,
                'explanation' => 'Analisis ditunda karena data belum lengkap pada kriteria: '.implode(', ', array_unique($missingCriteria)).'.',
                'is_test_data' => $isTestData,
                'analyzed_by' => $actor->id,
                'analyzed_at' => now(),
            ]);
        }

        $n1 = self::normalizeInverse($c1Raw, $normConfig->c1_min, $normConfig->c1_max);
        $n2 = self::normalizePositive($c2Raw, $normConfig->c2_min, $normConfig->c2_max);
        $n3 = self::normalizePositive($c3Raw, $normConfig->c3_min, $normConfig->c3_max);
        $n4 = self::normalizeInverse($c4Raw, $normConfig->c4_min, $normConfig->c4_max);

        $contribC1 = $w1 * $n1;
        $contribC2 = $w2 * $n2;
        $contribC3 = $w3 * $n3;
        $contribC4 = $w4 * $n4;

        $riskScore = $contribC1 + $contribC2 + $contribC3 + $contribC4;
        $riskCategory = self::classifyRisk($riskScore);

        $explanation = $this->buildDataDrivenExplanation($c1Raw, $c2Raw, $c3Raw, $c4Raw, [
            'Rata-rata Nilai (C1)' => $contribC1,
            'Penurunan Nilai (C2)' => $contribC2,
            'Mapel di Bawah KKM (C3)' => $contribC3,
            'Kehadiran (C4)' => $contribC4,
        ]);

        return StudentRiskAssessment::create([
            'risk_analysis_run_id' => $run->id,
            'student_id' => $student->id,
            'education_unit_id' => $student->education_unit_id,
            'classroom_id' => $student->classroom_id,
            'academic_year_id' => $academicYearId,
            'semester_id' => $semesterId,
            'previous_semester_id' => $previousSemester?->id,
            'version_number' => $nextVersion,
            'is_current' => true,
            'analysis_status' => 'completed',
            'missing_criteria' => [],
            'missing_notes' => [],
            'c1_value' => $c1Raw,
            'c2_value' => $c2Raw,
            'c3_value' => $c3Raw,
            'c4_value' => $c4Raw,
            'n1_value' => $n1,
            'n2_value' => $n2,
            'n3_value' => $n3,
            'n4_value' => $n4,
            'w1_value' => $w1,
            'w2_value' => $w2,
            'w3_value' => $w3,
            'w4_value' => $w4,
            'contrib_c1' => $contribC1,
            'contrib_c2' => $contribC2,
            'contrib_c3' => $contribC3,
            'contrib_c4' => $contribC4,
            'risk_score' => $riskScore,
            'risk_category' => $riskCategory,
            'explanation' => $explanation,
            'is_test_data' => $isTestData,
            'analyzed_by' => $actor->id,
            'analyzed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, float>  $contributions
     */
    private function buildDataDrivenExplanation(
        float $c1,
        float $c2,
        float $c3,
        float $c4,
        array $contributions
    ): string {
        arsort($contributions);
        $topFactor = array_key_first($contributions);
        $topContrib = $contributions[$topFactor] ?? 0.0;

        return sprintf(
            'Rata-rata nilai %.2f, penurunan %.2f poin, %.2f%% mapel di bawah KKM, dan kehadiran %.2f%%. Faktor penyumbang risiko terbesar saat ini adalah %s (kontribusi %.4f).',
            $c1,
            $c2,
            $c3,
            $c4,
            $topFactor,
            $topContrib
        );
    }
}
