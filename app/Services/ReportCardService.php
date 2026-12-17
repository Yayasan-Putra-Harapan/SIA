<?php

namespace App\Services;

use App\Enums\PromotionDecision;
use App\Enums\ReportCardStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\ReportCardHistory;
use App\Models\ReportCardTemplate;
use App\Models\ReportCardTemplateSubject;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportCardService
{
    public function __construct(
        private readonly AcademicGradeService $gradeService,
        private readonly AcademicAttendanceService $attendanceService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function resolveTemplateForUnit(EducationUnit $unit): ReportCardTemplate
    {
        $template = ReportCardTemplate::query()
            ->with('templateSubjects.subject:id,code,name,default_kkm,is_active')
            ->where('education_unit_id', $unit->id)
            ->where('is_active', true)
            ->orderByDesc('version_number')
            ->first();

        if ($template !== null) {
            return $template;
        }

        $level = strtolower((string) $unit->level);

        $template = new ReportCardTemplate([
            'template_key' => 'unit-' . $unit->id,
            'education_unit_id' => $unit->id,
            'school_level' => $level,
            'name' => 'Template Rapor ' . $unit->name,
            'version_number' => 1,
            'is_active' => true,
            'foundation_name' => 'YAYASAN PENDIDIKAN PUTRA HARAPAN PURWOKERTO',
            'school_name' => $unit->name,
            'school_address' => $unit->address ?: 'Jl. Pendidikan Putra Harapan, Purwokerto, Banyumas',
            'school_phone' => $unit->phone ?: '',
            'logo_path' => '/images/logo.png',
            'report_title' => 'LAPORAN HASIL BELAJAR PESERTA DIDIK',
            'subtitle' => 'Satuan Pendidikan ' . strtoupper($level),
            'issue_place' => 'Purwokerto',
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
        ]);

        $template->setRelation('templateSubjects', collect());

        return $template;
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array{grade: string, label: string}|null
     */
    public function resolvePredicate(?float $score, array $rules): ?array
    {
        if ($score === null) {
            return null;
        }

        foreach ($rules as $rule) {
            $min = (float) ($rule['min'] ?? 0);
            $max = (float) ($rule['max'] ?? 100);

            if ($score >= $min && $score <= $max) {
                return [
                    'grade' => (string) ($rule['grade'] ?? '-'),
                    'label' => (string) ($rule['label'] ?? ''),
                ];
            }
        }

        return null;
    }

    /**
     * Ambil daftar mata pelajaran dan nilai siswa sesuai kelas, unit, urutan template,
     * serta modul nilai yang sudah ada tanpa menghitung ulang rumus nilai.
     *
     * @return list<array<string, mixed>>
     */
    public function buildSubjectRows(
        Student $student,
        int $academicYearId,
        int $semesterId,
        ReportCardTemplate $template,
        ?Classroom $classroomOverride = null
    ): array {
        $classroom = $classroomOverride ?? $student->classroom;

        $grades = Grade::query()
            ->with('subject:id,code,name,default_kkm')
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester_id', $semesterId)
            ->get()
            ->keyBy('subject_id');

        // Mata pelajaran kelas diperoleh dari penugasan guru pada kelas terkait
        $classroomSubjectIds = collect();
        if ($classroom !== null) {
            $classroomSubjectIds = $this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->teacherAssignments()
                    ->where('classroom_id', (int) $classroom->id)
                    ->pluck('subject_id')
                    ->unique()
                    ->values()
                : TeacherAssignment::query()
                    ->where('classroom_id', $classroom->id)
                    ->pluck('subject_id')
                    ->unique()
                    ->values();
        }

        $templateConfigs = $template->templateSubjects->keyBy('subject_id');

        if ($classroomSubjectIds->isNotEmpty()) {
            $eligibleIds = $classroomSubjectIds->merge($grades->keys())->map(static fn ($id): int => (int) $id)->unique()->values();
            $subjects = $this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->subjects()
                    ->whereIn('id', $eligibleIds->all())
                    ->keyBy('id')
                : Subject::query()
                    ->whereIn('id', $eligibleIds)
                    ->get(['id', 'education_unit_id', 'code', 'name', 'default_kkm', 'is_active'])
                    ->keyBy('id');
        } else {
            // Jika kelas belum memiliki penugasan guru, gunakan mata pelajaran aktif unit + nilai yang sudah ada
            $unitSubjects = $this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->subjects()
                    ->where('education_unit_id', (int) $student->education_unit_id)
                    ->where('is_active', true)
                : Subject::query()
                    ->where('education_unit_id', $student->education_unit_id)
                    ->where('is_active', true)
                    ->get(['id', 'education_unit_id', 'code', 'name', 'default_kkm', 'is_active']);

            $subjects = $unitSubjects->keyBy('id');
            foreach ($grades as $grade) {
                if ($grade->subject !== null && ! $subjects->has($grade->subject_id)) {
                    $subjects->put($grade->subject_id, $grade->subject);
                }
            }
        }

        $predicateRules = is_array($template->predicate_rules) && count($template->predicate_rules) > 0
            ? $template->predicate_rules
            : ReportCardTemplate::defaultPredicateRules();

        $rows = [];

        foreach ($subjects as $subject) {
            /** @var ReportCardTemplateSubject|null $cfg */
            $cfg = $templateConfigs->get($subject->id);
            $grade = $grades->get($subject->id);

            // Jika Admin Sekolah menonaktifkan mapel di template dan belum ada nilai historis, lewati
            if ($cfg !== null && ! $cfg->is_included && $grade === null) {
                continue;
            }

            $finalScore = $grade !== null ? (float) $grade->final_score : null;
            $kkm = $grade !== null
                ? (float) $grade->kkm_snapshot
                : $this->gradeService->resolveKkm($subject, $academicYearId);

            $predicate = $template->show_predicate
                ? $this->resolvePredicate($finalScore, $predicateRules)
                : null;

            $description = null;
            if ($template->show_grade_description) {
                if ($grade !== null && filled($grade->notes)) {
                    $description = (string) $grade->notes;
                } elseif ($cfg !== null && filled($cfg->custom_description_template) && $finalScore !== null) {
                    $description = (string) $cfg->custom_description_template;
                }
            }

            $rows[] = [
                'subject_id' => $subject->id,
                'code' => $subject->code,
                'name' => $subject->name,
                'subject_group' => $cfg?->subject_group ?: 'Mata Pelajaran',
                'sort_order' => $cfg?->sort_order ?? (1000 + $subject->id),
                'final_score' => $finalScore,
                'kkm' => $kkm,
                'is_passed' => $finalScore !== null ? $grade->is_passed : null,
                'predicate_grade' => $predicate['grade'] ?? null,
                'predicate_label' => $predicate['label'] ?? null,
                'description' => $description,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return array_values($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $subjectRows
     * @return array<string, mixed>
     */
    public function evaluateCompleteness(
        Student $student,
        int $academicYearId,
        int $semesterId,
        ReportCardTemplate $template,
        array $subjectRows,
        ?ReportCard $reportCard = null
    ): array {
        $totalSubjects = count($subjectRows);
        $gradedSubjects = count(array_filter(
            $subjectRows,
            static fn (array $row): bool => $row['final_score'] !== null
        ));

        $gradesComplete = $totalSubjects > 0 && $gradedSubjects >= $totalSubjects;
        $attendanceSummary = $this->attendanceService->calculateStudentSemesterSummary(
            $student,
            $academicYearId,
            $semesterId
        );
        $attendanceAvailable = ! $template->show_attendance || (bool) ($attendanceSummary['has_data'] ?? false);
        $homeroomNotesFilled = ! $template->show_homeroom_notes || filled($reportCard?->homeroom_notes);

        $missingItems = [];

        if ($totalSubjects === 0) {
            $missingItems[] = 'Belum ada daftar mata pelajaran kelas/unit yang terhubung.';
        } elseif (! $gradesComplete) {
            $missingItems[] = sprintf('Nilai akademik belum lengkap (%d dari %d mata pelajaran terisi).', $gradedSubjects, $totalSubjects);
        }

        if (! $attendanceAvailable) {
            $missingItems[] = 'Data absensi semester ini belum tersedia pada modul absensi.';
        }

        if (! $homeroomNotesFilled) {
            $missingItems[] = 'Catatan perkembangan dari wali kelas belum diisi.';
        }

        return [
            'total_subjects' => $totalSubjects,
            'graded_subjects' => $gradedSubjects,
            'grades_complete' => $gradesComplete,
            'attendance_available' => $attendanceAvailable,
            'homeroom_notes_filled' => $homeroomNotesFilled,
            'missing_items' => $missingItems,
            'is_ready_to_publish' => empty($missingItems),
        ];
    }

    public function inferDefaultPhaseLabel(Student $student, ?Classroom $classroom = null): string
    {
        $cls = $classroom ?? $student->classroom;
        $level = strtolower((string) ($student->educationUnit?->level ?? ''));
        $gradeLevel = strtoupper(trim((string) ($cls?->grade_level ?? '')));

        if ($level === 'sd') {
            return match (true) {
                in_array($gradeLevel, ['I', 'II', '1', '2'], true) => 'Fase A (Kelas ' . $gradeLevel . ')',
                in_array($gradeLevel, ['III', 'IV', '3', '4'], true) => 'Fase B (Kelas ' . $gradeLevel . ')',
                in_array($gradeLevel, ['V', 'VI', '5', '6'], true) => 'Fase C (Kelas ' . $gradeLevel . ')',
                default => $gradeLevel !== '' ? 'Tingkat ' . $gradeLevel : '-',
            };
        }

        if ($level === 'smp') {
            return $gradeLevel !== '' ? 'Fase D (Kelas ' . $gradeLevel . ')' : 'Fase D';
        }

        if ($level === 'sma') {
            return match (true) {
                in_array($gradeLevel, ['X', '10'], true) => 'Fase E (Kelas ' . $gradeLevel . ')',
                in_array($gradeLevel, ['XI', 'XII', '11', '12'], true) => 'Fase F (Kelas ' . $gradeLevel . ')',
                default => $gradeLevel !== '' ? 'Tingkat ' . $gradeLevel : '-',
            };
        }

        return $gradeLevel !== '' ? 'Tingkat ' . $gradeLevel : strtoupper($level);
    }

    /**
     * Bangun struktur dokumen rapor lengkap untuk pratinjau A4 dan pembuatan PDF.
     * Jika rapor sudah diterbitkan dan memiliki snapshot historis, selalu gunakan snapshot agar tidak berubah.
     *
     * @return array<string, mixed>
     */
    public function resolveDocumentPayload(
        Student $student,
        AcademicYear $academicYear,
        Semester $semester,
        ?ReportCard $reportCard = null,
        bool $ignorePublishedSnapshot = false
    ): array {
        $student->loadMissing(['educationUnit', 'classroom.homeroomTeacher', 'guardian']);

        if (
            ! $ignorePublishedSnapshot
            && $reportCard !== null
            && $reportCard->isPublished()
            && is_array($reportCard->published_snapshot)
            && ! empty($reportCard->published_snapshot)
        ) {
            return $reportCard->published_snapshot;
        }

        $unit = $reportCard?->educationUnit ?? $student->educationUnit;
        if ($unit === null) {
            $unit = $this->mdmRepository->isLiveMode()
                ? ($this->mdmRepository->findUnit((int) ($student->education_unit_id ?? 0))
                    ?? $this->mdmRepository->units()->first())
                : EducationUnit::query()->find($student->education_unit_id);
        }
        $unit ??= new EducationUnit([
            'id' => (int) ($student->education_unit_id ?? 0),
            'code' => '-',
            'name' => 'Unit Pendidikan Putra Harapan',
            'level' => 'sd',
        ]);
        $classroom = $reportCard?->classroom ?? $student->classroom;

        $template = ($reportCard?->report_card_template_id !== null)
            ? ReportCardTemplate::query()
                ->with('templateSubjects.subject:id,code,name,default_kkm,is_active')
                ->find($reportCard->report_card_template_id) ?? $this->resolveTemplateForUnit($unit)
            : $this->resolveTemplateForUnit($unit);

        $subjectRows = $this->buildSubjectRows($student, $academicYear->id, $semester->id, $template, $classroom);
        $completeness = $this->evaluateCompleteness($student, $academicYear->id, $semester->id, $template, $subjectRows, $reportCard);
        $attendance = $this->attendanceService->calculateStudentSemesterSummary($student, $academicYear->id, $semester->id);

        $extracurricularRecords = StudentExtracurricular::query()
            ->with('extracurricular:id,name,coach_name')
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYear->id)
            ->where('semester_id', $semester->id)
            ->where('status', 'approved')
            ->orderBy('id')
            ->get()
            ->map(static fn (StudentExtracurricular $item): array => [
                'id' => $item->id,
                'name' => $item->extracurricular?->name ?? '-',
                'participation_note' => $item->participation_note ?: '-',
                'predicate' => $item->predicate ?: '-',
                'description' => $item->description ?: '-',
                'coach_name' => $item->coach_name_override ?: ($item->extracurricular?->coach_name ?? '-'),
            ])
            ->values()
            ->all();

        $gradedScores = array_values(array_filter(
            array_map(static fn (array $r): ?float => $r['final_score'], $subjectRows),
            static fn (?float $v): bool => $v !== null
        ));

        $averageScore = count($gradedScores) > 0
            ? round(array_sum($gradedScores) / count($gradedScores), 2)
            : null;
        $passedCount = count(array_filter($subjectRows, static fn (array $r): bool => $r['is_passed'] === true));

        $homeroomTeacherName = $reportCard?->homeroom_teacher_name
            ?: ($classroom?->homeroomTeacher?->full_name ?? null);

        $birthDateFormatted = $student->birth_date !== null
            ? Carbon::parse($student->birth_date)->translatedFormat('d F Y')
            : null;
        $birthInfo = match (true) {
            filled($student->birth_place) && $birthDateFormatted !== null => "{$student->birth_place}, {$birthDateFormatted}",
            filled($student->birth_place) => (string) $student->birth_place,
            $birthDateFormatted !== null => $birthDateFormatted,
            default => '-',
        };

        $issueDate = $template->issue_date !== null
            ? Carbon::parse($template->issue_date)->translatedFormat('d F Y')
            : ($semester->end_date !== null
                ? Carbon::parse($semester->end_date)->translatedFormat('d F Y')
                : now()->translatedFormat('d F Y'));

        $statusEnum = $reportCard?->statusEnum() ?? ($completeness['is_ready_to_publish']
            ? ReportCardStatus::SIAP_DITERBITKAN
            : ReportCardStatus::BELUM_LENGKAP);

        $promotionEnum = $reportCard?->promotionEnum() ?? PromotionDecision::BELUM_DITETAPKAN;

        return [
            'meta' => [
                'report_card_id' => $reportCard?->id,
                'status' => $statusEnum->value,
                'status_label' => $statusEnum->label(),
                'version' => $reportCard?->version ?? 1,
                'is_test_data' => (bool) ($reportCard?->is_test_data ?? false),
                'published_at' => $reportCard?->published_at?->translatedFormat('d F Y H:i'),
                'published_by_name' => $reportCard?->publishedByUser?->name,
            ],
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'version_number' => $template->version_number,
                'school_level' => strtolower((string) ($template->school_level ?: $unit->level)),
                'foundation_name' => $template->foundation_name,
                'school_name' => $template->school_name ?: $unit->name,
                'school_address' => $template->school_address ?: ($unit->address ?: 'Purwokerto, Jawa Tengah'),
                'school_phone' => $template->school_phone ?: ($unit->phone ?? ''),
                'logo_path' => $template->logo_path ?: '/images/logo.png',
                'report_title' => $template->report_title,
                'subtitle' => $template->subtitle,
                'issue_place' => $template->issue_place ?: 'Purwokerto',
                'issue_date' => $issueDate,
                'principal_name' => $template->principal_name ?: 'Kepala Sekolah ' . $unit->code,
                'principal_nip' => $template->principal_nip,
                'show_nisn' => (bool) $template->show_nisn,
                'show_birth_info' => (bool) $template->show_birth_info,
                'show_gender' => (bool) $template->show_gender,
                'show_phase' => (bool) $template->show_phase,
                'show_student_address' => (bool) $template->show_student_address,
                'show_predicate' => (bool) $template->show_predicate,
                'show_grade_description' => (bool) $template->show_grade_description,
                'show_subject_groups' => (bool) $template->show_subject_groups,
                'show_extracurricular' => (bool) $template->show_extracurricular,
                'show_attendance' => (bool) $template->show_attendance,
                'show_homeroom_notes' => (bool) $template->show_homeroom_notes,
                'show_promotion_decision' => (bool) $template->show_promotion_decision,
                'show_parent_signature' => (bool) $template->show_parent_signature,
            ],
            'academic_period' => [
                'academic_year_id' => $academicYear->id,
                'academic_year_name' => $academicYear->name,
                'semester_id' => $semester->id,
                'semester_name' => $semester->name,
                'semester_type' => $semester->type,
            ],
            'student' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'nis' => $student->nis ?: '-',
                'nisn' => $student->nisn ?: '-',
                'birth_info' => $birthInfo,
                'gender_label' => match ($student->gender) {
                    'L' => 'Laki-laki',
                    'P' => 'Perempuan',
                    default => '-',
                },
                'address' => $student->address ?: '-',
                'school_name' => $template->school_name ?: $unit->name,
                'unit_code' => $unit->code,
                'unit_level' => strtolower((string) $unit->level),
                'classroom_name' => $classroom?->name ?: 'Belum ditempatkan',
                'grade_level' => $classroom?->grade_level ?: '-',
                'phase_label' => $reportCard?->phase_label ?: $this->inferDefaultPhaseLabel($student, $classroom),
                'homeroom_teacher_name' => $homeroomTeacherName ?: 'Belum ditetapkan',
                'guardian_name' => $student->guardian?->father_name
                    ?: ($student->guardian?->mother_name
                        ?: ($student->guardian?->guardian_name ?? null)),
            ],
            'subjects' => $subjectRows,
            'academic_summary' => [
                'total_subjects' => count($subjectRows),
                'graded_subjects' => count($gradedScores),
                'average_score' => $averageScore,
                'passed_count' => $passedCount,
            ],
            'extracurriculars' => $extracurricularRecords,
            'attendance' => [
                'hadir_count' => (int) ($attendance['hadir_count'] ?? 0),
                'sakit_count' => (int) ($attendance['sakit_count'] ?? 0),
                'izin_count' => (int) ($attendance['izin_count'] ?? 0),
                'alpa_count' => (int) ($attendance['alpa_count'] ?? 0),
                'valid_days_count' => (int) ($attendance['valid_days_count'] ?? 0),
                'attendance_percentage' => $attendance['attendance_percentage'] ?? null,
                'has_data' => (bool) ($attendance['has_data'] ?? false),
            ],
            'notes' => [
                'homeroom_notes' => $reportCard?->homeroom_notes,
                'homeroom_recommendation' => $reportCard?->homeroom_recommendation,
                'other_notes' => $reportCard?->other_notes,
            ],
            'promotion' => [
                'status' => $promotionEnum->value,
                'status_label' => $promotionEnum->label(),
                'note' => $reportCard?->promotion_note,
            ],
            'completeness' => $completeness,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function saveReportCardDraft(
        Student $student,
        AcademicYear $academicYear,
        Semester $semester,
        array $attributes,
        User $actor
    ): ReportCard {
        $student->loadMissing(['educationUnit', 'classroom.homeroomTeacher']);
        $unit = $student->educationUnit;
        $classroom = $student->classroom;

        if ($unit === null || $classroom === null) {
            throw ValidationException::withMessages([
                'student_id' => 'Siswa harus terdaftar pada unit pendidikan dan kelas aktif sebelum rapor dibuat.',
            ]);
        }

        return DB::transaction(function () use ($student, $unit, $classroom, $academicYear, $semester, $attributes, $actor): ReportCard {
            $existing = ReportCard::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('semester_id', $semester->id)
                ->lockForUpdate()
                ->first();

            $isCorrection = $existing !== null && $existing->isPublished();
            if ($isCorrection && blank($attributes['correction_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'correction_reason' => 'Perubahan rapor yang sudah diterbitkan wajib menyertakan alasan koreksi.',
                ]);
            }

            $template = $this->resolveTemplateForUnit($unit);
            $templateId = $template->exists ? $template->id : $existing?->report_card_template_id;

            $previousStatus = $existing?->status;
            $previousSnapshot = $existing?->published_snapshot;

            $reportCard = $existing ?? new ReportCard([
                'student_id' => $student->id,
                'education_unit_id' => $unit->id,
                'classroom_id' => $classroom->id,
                'academic_year_id' => $academicYear->id,
                'semester_id' => $semester->id,
                'created_by' => $actor->id,
            ]);

            $reportCard->fill([
                'education_unit_id' => $unit->id,
                'classroom_id' => $classroom->id,
                'report_card_template_id' => $templateId,
                'template_version' => $template->version_number,
                'phase_label' => $attributes['phase_label'] ?? $reportCard->phase_label ?? $this->inferDefaultPhaseLabel($student, $classroom),
                'homeroom_teacher_name' => $attributes['homeroom_teacher_name'] ?? $reportCard->homeroom_teacher_name ?? $classroom->homeroomTeacher?->full_name,
                'homeroom_notes' => $attributes['homeroom_notes'] ?? $reportCard->homeroom_notes,
                'homeroom_recommendation' => $attributes['homeroom_recommendation'] ?? $reportCard->homeroom_recommendation,
                'other_notes' => $attributes['other_notes'] ?? $reportCard->other_notes,
                'promotion_status' => $attributes['promotion_status'] ?? $reportCard->promotion_status ?? PromotionDecision::BELUM_DITETAPKAN->value,
                'promotion_note' => $attributes['promotion_note'] ?? $reportCard->promotion_note,
                'updated_by' => $actor->id,
            ]);

            $subjectRows = $this->buildSubjectRows($student, $academicYear->id, $semester->id, $template, $classroom);
            $completeness = $this->evaluateCompleteness($student, $academicYear->id, $semester->id, $template, $subjectRows, $reportCard);
            $reportCard->completeness_details = $completeness;

            if ($isCorrection) {
                $reportCard->version = ($reportCard->version ?? 1) + 1;
                $reportCard->status = ReportCardStatus::DITERBITKAN->value;
                $reportCard->published_at = now();
                $reportCard->published_by = $actor->id;
                $reportCard->save();

                $reportCard->published_snapshot = $this->resolveDocumentPayload($student, $academicYear, $semester, $reportCard, true);
                $reportCard->save();

                ReportCardHistory::create([
                    'report_card_id' => $reportCard->id,
                    'action' => 'correction_republished',
                    'previous_status' => $previousStatus,
                    'new_status' => ReportCardStatus::DITERBITKAN->value,
                    'version_number' => $reportCard->version,
                    'reason' => (string) $attributes['correction_reason'],
                    'snapshot_payload' => $previousSnapshot,
                    'changed_by' => $actor->id,
                    'created_at' => now(),
                ]);
            } else {
                $requestedDraft = (bool) ($attributes['keep_as_draft'] ?? false);
                $nextStatus = $completeness['is_ready_to_publish']
                    ? ($requestedDraft ? ReportCardStatus::DRAFT->value : ReportCardStatus::SIAP_DITERBITKAN->value)
                    : ReportCardStatus::BELUM_LENGKAP->value;

                $reportCard->status = $nextStatus;
                $reportCard->save();

                ReportCardHistory::create([
                    'report_card_id' => $reportCard->id,
                    'action' => $existing === null ? 'created' : 'updated',
                    'previous_status' => $previousStatus,
                    'new_status' => $nextStatus,
                    'version_number' => $reportCard->version ?? 1,
                    'reason' => $existing === null
                        ? 'Pembuatan data rapor peserta didik.'
                        : 'Pembaruan catatan/status kelengkapan rapor.',
                    'changed_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            return $reportCard->fresh([
                'student.educationUnit',
                'student.classroom',
                'academicYear',
                'semester',
                'publishedByUser',
            ]);
        });
    }

    public function publishReportCard(
        Student $student,
        AcademicYear $academicYear,
        Semester $semester,
        User $actor
    ): ReportCard {
        $student->loadMissing(['educationUnit', 'classroom.homeroomTeacher']);
        $unit = $student->educationUnit;
        $classroom = $student->classroom;

        if ($unit === null || $classroom === null) {
            throw ValidationException::withMessages([
                'student_id' => 'Siswa harus terdaftar pada unit pendidikan dan kelas aktif untuk menerbitkan rapor.',
            ]);
        }

        return DB::transaction(function () use ($student, $unit, $classroom, $academicYear, $semester, $actor): ReportCard {
            $reportCard = ReportCard::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('semester_id', $semester->id)
                ->lockForUpdate()
                ->first();

            if ($reportCard === null) {
                $reportCard = ReportCard::create([
                    'student_id' => $student->id,
                    'education_unit_id' => $unit->id,
                    'classroom_id' => $classroom->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                    'phase_label' => $this->inferDefaultPhaseLabel($student, $classroom),
                    'homeroom_teacher_name' => $classroom->homeroomTeacher?->full_name,
                    'promotion_status' => PromotionDecision::BELUM_DITETAPKAN->value,
                    'status' => ReportCardStatus::BELUM_LENGKAP->value,
                    'version' => 1,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            }

            $template = $this->resolveTemplateForUnit($unit);
            $subjectRows = $this->buildSubjectRows($student, $academicYear->id, $semester->id, $template, $classroom);
            $completeness = $this->evaluateCompleteness($student, $academicYear->id, $semester->id, $template, $subjectRows, $reportCard);

            $reportCard->completeness_details = $completeness;
            $reportCard->report_card_template_id = $template->exists ? $template->id : $reportCard->report_card_template_id;
            $reportCard->template_version = $template->version_number;

            if (! $completeness['is_ready_to_publish']) {
                $reportCard->status = ReportCardStatus::BELUM_LENGKAP->value;
                $reportCard->save();

                throw ValidationException::withMessages([
                    'publish' => 'Rapor belum dapat diterbitkan karena komponen wajib belum lengkap: ' . implode(' ', $completeness['missing_items']),
                ]);
            }

            $previousStatus = $reportCard->status;
            $isRepublish = $reportCard->isPublished();

            $reportCard->version = $isRepublish ? ($reportCard->version + 1) : ($reportCard->version ?: 1);
            $reportCard->status = ReportCardStatus::DITERBITKAN->value;
            $reportCard->published_at = now();
            $reportCard->published_by = $actor->id;
            $reportCard->updated_by = $actor->id;
            $reportCard->save();

            $reportCard->published_snapshot = $this->resolveDocumentPayload($student, $academicYear, $semester, $reportCard, true);
            $reportCard->save();

            ReportCardHistory::create([
                'report_card_id' => $reportCard->id,
                'action' => $isRepublish ? 'republished' : 'published',
                'previous_status' => $previousStatus,
                'new_status' => ReportCardStatus::DITERBITKAN->value,
                'version_number' => $reportCard->version,
                'reason' => $isRepublish
                    ? 'Penerbitan ulang versi rapor setelah pembaruan.'
                    : 'Penerbitan resmi rapor peserta didik.',
                'snapshot_payload' => $reportCard->published_snapshot,
                'changed_by' => $actor->id,
                'created_at' => now(),
            ]);

            return $reportCard;
        });
    }

    /**
     * Simpan pengaturan template rapor beserta versi baru jika template sebelumnya dipakai rapor terbit.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $subjectConfigs
     */
    public function saveTemplateVersion(
        EducationUnit $unit,
        array $data,
        array $subjectConfigs,
        User $actor
    ): ReportCardTemplate {
        return DB::transaction(function () use ($unit, $data, $subjectConfigs, $actor): ReportCardTemplate {
            $current = ReportCardTemplate::query()
                ->where('education_unit_id', $unit->id)
                ->where('is_active', true)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            $hasPublishedHistory = $current !== null
                && $current->reportCards()->where('status', ReportCardStatus::DITERBITKAN->value)->exists();

            $attributes = [
                'template_key' => $current?->template_key ?? ('unit-' . $unit->id),
                'education_unit_id' => $unit->id,
                'school_level' => strtolower((string) $unit->level),
                'name' => $data['name'],
                'foundation_name' => $data['foundation_name'],
                'school_name' => $data['school_name'],
                'school_address' => $data['school_address'] ?? null,
                'school_phone' => $data['school_phone'] ?? null,
                'logo_path' => ($data['logo_path'] ?? null) ?: '/images/logo.png',
                'report_title' => $data['report_title'],
                'subtitle' => $data['subtitle'] ?? null,
                'issue_place' => $data['issue_place'],
                'issue_date' => $data['issue_date'] ?? null,
                'principal_name' => $data['principal_name'] ?? null,
                'principal_nip' => $data['principal_nip'] ?? null,
                'show_nisn' => (bool) ($data['show_nisn'] ?? true),
                'show_birth_info' => (bool) ($data['show_birth_info'] ?? true),
                'show_gender' => (bool) ($data['show_gender'] ?? true),
                'show_phase' => (bool) ($data['show_phase'] ?? true),
                'show_student_address' => (bool) ($data['show_student_address'] ?? true),
                'show_predicate' => (bool) ($data['show_predicate'] ?? true),
                'show_grade_description' => (bool) ($data['show_grade_description'] ?? true),
                'show_subject_groups' => (bool) ($data['show_subject_groups'] ?? false),
                'show_extracurricular' => (bool) ($data['show_extracurricular'] ?? true),
                'show_attendance' => (bool) ($data['show_attendance'] ?? true),
                'show_homeroom_notes' => (bool) ($data['show_homeroom_notes'] ?? true),
                'show_promotion_decision' => (bool) ($data['show_promotion_decision'] ?? true),
                'show_parent_signature' => (bool) ($data['show_parent_signature'] ?? true),
                'predicate_rules' => $data['predicate_rules'] ?? ReportCardTemplate::defaultPredicateRules(),
                'notes' => $data['notes'] ?? null,
                'updated_by' => $actor->id,
            ];

            if ($current === null || $hasPublishedHistory) {
                if ($current !== null) {
                    $current->update(['is_active' => false]);
                }

                $target = ReportCardTemplate::create([
                    ...$attributes,
                    'version_number' => $current !== null ? ($current->version_number + 1) : 1,
                    'is_active' => true,
                    'created_by' => $actor->id,
                ]);
            } else {
                $current->update([
                    ...$attributes,
                    'version_number' => $current->version_number + 1,
                ]);
                $target = $current->fresh();
            }

            // Sinkronkan urutan & pengelompokan mata pelajaran unit
            $validSubjectIds = $this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->subjects()
                    ->where('education_unit_id', (int) $unit->id)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : Subject::query()
                    ->where('education_unit_id', $unit->id)
                    ->pluck('id')
                    ->all();

            $target->templateSubjects()->delete();

            foreach ($subjectConfigs as $index => $cfg) {
                $subjectId = (int) ($cfg['subject_id'] ?? 0);
                if (! in_array($subjectId, $validSubjectIds, true)) {
                    continue;
                }

                ReportCardTemplateSubject::create([
                    'report_card_template_id' => $target->id,
                    'subject_id' => $subjectId,
                    'subject_group' => filled($cfg['subject_group'] ?? null) ? (string) $cfg['subject_group'] : null,
                    'sort_order' => (int) ($cfg['sort_order'] ?? ($index + 1)),
                    'is_included' => (bool) ($cfg['is_included'] ?? true),
                    'custom_description_template' => filled($cfg['custom_description_template'] ?? null)
                        ? (string) $cfg['custom_description_template']
                        : null,
                ]);
            }

            return $target->load('templateSubjects.subject');
        });
    }

    /**
     * Pastikan unit pendidikan memiliki template rapor tersimpan di database lokal.
     */
    public function ensurePersistedTemplateForUnit(EducationUnit $unit): ReportCardTemplate
    {
        $existing = ReportCardTemplate::query()
            ->with('templateSubjects.subject:id,code,name,default_kkm,is_active')
            ->where('education_unit_id', $unit->id)
            ->where('is_active', true)
            ->orderByDesc('version_number')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $level = strtolower((string) $unit->level);

        return ReportCardTemplate::query()->firstOrCreate(
            [
                'template_key' => 'unit-' . $unit->id,
                'is_active' => true,
            ],
            [
                'education_unit_id' => $unit->id,
                'school_level' => $level,
                'name' => 'Template Rapor ' . $unit->name,
                'version_number' => 1,
                'foundation_name' => 'YAYASAN PENDIDIKAN PUTRA HARAPAN PURWOKERTO',
                'school_name' => $unit->name,
                'school_address' => $unit->address ?: 'Jl. Pendidikan Putra Harapan, Purwokerto, Banyumas',
                'school_phone' => $unit->phone ?: '',
                'logo_path' => '/images/logo.png',
                'report_title' => 'LAPORAN HASIL BELAJAR PESERTA DIDIK',
                'subtitle' => 'Satuan Pendidikan ' . strtoupper($level),
                'issue_place' => 'Purwokerto',
                'principal_name' => 'Kepala Sekolah ' . $unit->code,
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
            ]
        )->load('templateSubjects.subject:id,code,name,default_kkm,is_active');
    }

    /**
     * Otomatis sinkronkan / perbarui dokumen rapor siswa setelah nilai akademik masuk atau diubah.
     */
    public function syncAfterGradeChange(
        int $studentId,
        int $academicYearId,
        int $semesterId,
        ?User $actor = null,
        bool $autoPublishWhenReady = false
    ): ?ReportCard {
        $isLive = $this->mdmRepository->isLiveMode();

        $student = $isLive
            ? $this->mdmRepository->findStudent($studentId)
            : Student::query()->with(['educationUnit', 'classroom.homeroomTeacher', 'guardian'])->find($studentId);

        $academicYear = $isLive
            ? $this->mdmRepository->findAcademicYear($academicYearId)
            : AcademicYear::query()->find($academicYearId);

        $semester = $isLive
            ? $this->mdmRepository->findSemester($semesterId)
            : Semester::query()->find($semesterId);

        if ($student === null || $academicYear === null || $semester === null) {
            return null;
        }

        $unit = $student->educationUnit;
        $classroom = $student->classroom;
        if ($unit === null) {
            return null;
        }

        $template = $this->ensurePersistedTemplateForUnit($unit);
        $subjectRows = $this->buildSubjectRows($student, $academicYear->id, $semester->id, $template, $classroom);

        return DB::transaction(function () use (
            $student,
            $unit,
            $classroom,
            $academicYear,
            $semester,
            $template,
            $subjectRows,
            $actor,
            $autoPublishWhenReady
        ): ReportCard {
            $reportCard = ReportCard::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('semester_id', $semester->id)
                ->lockForUpdate()
                ->first();

            if ($reportCard === null) {
                $reportCard = new ReportCard([
                    'student_id' => $student->id,
                    'education_unit_id' => $unit->id,
                    'classroom_id' => $classroom?->id,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                    'phase_label' => $this->inferDefaultPhaseLabel($student, $classroom),
                    'homeroom_teacher_name' => $classroom?->homeroomTeacher?->full_name,
                    'homeroom_notes' => $autoPublishWhenReady
                        ? 'Menunjukkan perkembangan akademik dan sikap belajar yang baik sepanjang semester.'
                        : null,
                    'homeroom_recommendation' => $autoPublishWhenReady
                        ? 'Pertahankan kedisiplinan dan tingkatkan prestasi pada semester berikutnya.'
                        : null,
                    'promotion_status' => $semester->type === 'genap' && in_array(strtolower((string) $unit->level), ['sd', 'smp', 'sma'], true)
                        ? PromotionDecision::NAIK_KELAS->value
                        : PromotionDecision::LANJUT_SEMESTER->value,
                    'status' => ReportCardStatus::BELUM_LENGKAP->value,
                    'version' => 1,
                    'created_by' => $actor?->id,
                ]);
            }

            $reportCard->education_unit_id = $unit->id;
            $reportCard->classroom_id = $classroom?->id ?? $reportCard->classroom_id;
            $reportCard->report_card_template_id = $template->id;
            $reportCard->template_version = $template->version_number;
            if (blank($reportCard->homeroom_teacher_name)) {
                $reportCard->homeroom_teacher_name = $classroom?->homeroomTeacher?->full_name;
            }
            if (blank($reportCard->phase_label)) {
                $reportCard->phase_label = $this->inferDefaultPhaseLabel($student, $classroom);
            }
            $reportCard->updated_by = $actor?->id ?? $reportCard->updated_by;

            $completeness = $this->evaluateCompleteness($student, $academicYear->id, $semester->id, $template, $subjectRows, $reportCard);
            $reportCard->completeness_details = $completeness;

            if ($reportCard->isPublished()) {
                $reportCard->save();
                $reportCard->published_snapshot = $this->resolveDocumentPayload($student, $academicYear, $semester, $reportCard, true);
                $reportCard->save();

                return $reportCard;
            }

            if ($autoPublishWhenReady && $completeness['is_ready_to_publish']) {
                $reportCard->status = ReportCardStatus::DITERBITKAN->value;
                $reportCard->published_at = $reportCard->published_at ?? now();
                $reportCard->published_by = $actor?->id ?? $reportCard->published_by;
                $reportCard->save();
                $reportCard->published_snapshot = $this->resolveDocumentPayload($student, $academicYear, $semester, $reportCard, true);
                $reportCard->save();

                return $reportCard;
            }

            $reportCard->status = $completeness['is_ready_to_publish']
                ? ReportCardStatus::SIAP_DITERBITKAN->value
                : ReportCardStatus::BELUM_LENGKAP->value;
            $reportCard->save();

            return $reportCard;
        });
    }
}
