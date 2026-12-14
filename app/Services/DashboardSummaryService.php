<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AhpEvaluator;
use App\Models\Alumnus;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\LegalizationRequest;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TracerStudyResponse;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\Request;

class DashboardSummaryService
{
    public function __construct(
        private readonly AhpWeightResolverService $ahpWeightResolver,
        private readonly CorePlatformIntegrationService $corePlatformService,
        private readonly AcademicGradeService $gradeService,
        private readonly AcademicAttendanceService $attendanceService,
        private readonly RiskScoringService $riskScoringService,
        private readonly MdmRepository $mdmRepository
    ) {}

    /**
     * Ringkasan terintegrasi untuk Admin Yayasan lintas seluruh unit (KB, TK, SD, SMP, SMA, Boarding School).
     *
     * @return array<string, mixed>
     */
    public function forAdminYayasan(Request $request): array
    {
        $isLive = $this->mdmRepository->isLiveMode();

        $academicYears = $isLive
            ? $this->mdmRepository->academicYears()
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values()
            : AcademicYear::query()
                ->with('semesters:id,academic_year_id,type,name,is_active')
                ->orderByDesc('is_active')
                ->orderByDesc('name')
                ->get(['id', 'education_unit_id', 'name', 'is_active']);

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $unitFilter = (string) $request->string('education_unit_id', 'all');
        $levelFilter = (string) $request->string('level', 'all');

        if ($isLive) {
            $mdmStudents = $this->mdmRepository->students();
            $mdmTeachers = $this->mdmRepository->teachers();
            $mdmClassrooms = $this->mdmRepository->classrooms();

            $activeStudentsByUnit = $mdmStudents->where('status', StudentStatus::AKTIF->value)->groupBy('education_unit_id');
            $teachersByUnit = $mdmTeachers->groupBy('education_unit_id');
            $classesByUnit = $mdmClassrooms->groupBy('education_unit_id');

            $allUnits = $this->mdmRepository->units()->sortBy('id')->values()->map(function (EducationUnit $unit) use ($activeStudentsByUnit, $teachersByUnit, $classesByUnit): EducationUnit {
                $unit->setAttribute('students_count', $activeStudentsByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('teachers_count', $teachersByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('classrooms_count', $classesByUnit->get($unit->id, collect())->count());

                return $unit;
            });
        } else {
            $allUnits = EducationUnit::query()
                ->withCount([
                    'teachers',
                    'classrooms',
                    'students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value),
                ])
                ->orderBy('id')
                ->get();
        }

        $matchingUnitIds = $allUnits->filter(function (EducationUnit $unit) use ($unitFilter, $levelFilter): bool {
            if ($unitFilter !== '' && $unitFilter !== 'all' && (int) $unitFilter !== $unit->id) {
                return false;
            }
            if ($levelFilter !== '' && $levelFilter !== 'all' && strtolower($levelFilter) !== strtolower($unit->level)) {
                return false;
            }

            return true;
        })->pluck('id')->all();

        $unitScopeIds = $matchingUnitIds !== [] ? $matchingUnitIds : [0];

        if ($isLive) {
            $activeStudentsCount = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->whereIn('education_unit_id', $unitScopeIds)
                ->count();
            $teachersCount = $this->mdmRepository->teachers()->whereIn('education_unit_id', $unitScopeIds)->count();
            $classroomsCount = $this->mdmRepository->classrooms()->whereIn('education_unit_id', $unitScopeIds)->count();
        } else {
            $activeStudentsCount = Student::query()
                ->where('status', StudentStatus::AKTIF->value)
                ->whereIn('education_unit_id', $unitScopeIds)
                ->count();
            $teachersCount = Teacher::query()->whereIn('education_unit_id', $unitScopeIds)->count();
            $classroomsCount = Classroom::query()->whereIn('education_unit_id', $unitScopeIds)->count();
        }
        $alumniCount = Alumnus::query()->whereIn('education_unit_id', $unitScopeIds)->count();
        $legalizationCount = LegalizationRequest::query()->whereIn('education_unit_id', $unitScopeIds)->count();
        $tracerResponseCount = TracerStudyResponse::query()
            ->where('status', 'submitted')
            ->whereHas('alumnus', fn ($q) => $q->whereIn('education_unit_id', $unitScopeIds))
            ->count();

        // Nilai & Absensi sesuai periode & unit terpilih
        $gradeAgg = Grade::query()
            ->whereIn('education_unit_id', $unitScopeIds)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
            ->selectRaw('COUNT(*) as total_count, AVG(final_score) as avg_score, SUM(CASE WHEN is_passed = 1 THEN 1 ELSE 0 END) as passed_count')
            ->first();

        $gradesTotal = (int) ($gradeAgg?->total_count ?? 0);
        $gradeSummary = [
            'total_records' => $gradesTotal,
            'average_score' => $gradesTotal > 0 ? round((float) $gradeAgg->avg_score, 2) : null,
            'passed_percentage' => $gradesTotal > 0 ? round(((int) $gradeAgg->passed_count / $gradesTotal) * 100, 1) : null,
        ];

        $attendanceAgg = Attendance::query()
            ->whereIn('education_unit_id', $unitScopeIds)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
            ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir_count', [AttendanceStatus::HADIR->value])
            ->first();

        $attTotal = (int) ($attendanceAgg?->total_count ?? 0);
        $attendanceSummary = [
            'total_records' => $attTotal,
            'hadir_count' => (int) ($attendanceAgg?->hadir_count ?? 0),
            'attendance_percentage' => $attTotal > 0 ? round(((int) $attendanceAgg->hadir_count / $attTotal) * 100, 2) : null,
        ];

        // Siswa per jenjang & per kelas
        $studentsByLevel = $allUnits
            ->whereIn('id', $unitScopeIds)
            ->groupBy('level')
            ->map(fn ($rows, $lvl): array => [
                'level' => strtoupper((string) $lvl),
                'students_count' => $rows->sum('students_count'),
            ])
            ->values();

        if ($isLive) {
            $activeStudentsByClass = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->groupBy('classroom_id');

            $studentsByClass = $this->mdmRepository->classrooms()
                ->whereIn('education_unit_id', $unitScopeIds)
                ->map(fn (Classroom $c): array => [
                    'classroom_name' => $c->name,
                    'unit_code' => $c->educationUnit?->code ?? '-',
                    'students_count' => $activeStudentsByClass->get($c->id, collect())->count(),
                ])
                ->sortByDesc('students_count')
                ->take(12)
                ->values();
        } else {
            $studentsByClass = Classroom::query()
                ->with('educationUnit:id,code')
                ->withCount(['students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value)])
                ->whereIn('education_unit_id', $unitScopeIds)
                ->orderByDesc('students_count')
                ->limit(12)
                ->get()
                ->map(fn (Classroom $c): array => [
                    'classroom_name' => $c->name,
                    'unit_code' => $c->educationUnit?->code ?? '-',
                    'students_count' => $c->students_count,
                ])
                ->values();
        }

        // Risk Scoring lintas SD/SMP/SMA + pengelompokan otomatis Bahaya & Warning per kelas
        $riskRows = StudentRiskAssessment::query()
            ->with([
                'student:id,nis,full_name',
                'educationUnit:id,code,name,level',
                'classroom:id,name',
            ])
            ->where('is_current', true)
            ->whereIn('education_unit_id', $unitScopeIds)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
            ->orderByDesc('risk_score')
            ->get();

        $completedRisk = $riskRows->where('analysis_status', 'completed');
        $riskSummary = [
            'sd_analyzed' => $completedRisk->filter(fn ($r) => strtolower((string) $r->educationUnit?->level) === 'sd')->count(),
            'smp_analyzed' => $completedRisk->filter(fn ($r) => strtolower((string) $r->educationUnit?->level) === 'smp')->count(),
            'sma_analyzed' => $completedRisk->filter(fn ($r) => strtolower((string) $r->educationUnit?->level) === 'sma')->count(),
            'low_count' => $completedRisk->where('risk_category', 'rendah')->count(),
            'medium_count' => $completedRisk->where('risk_category', 'sedang')->count(),
            'high_count' => $completedRisk->where('risk_category', 'tinggi')->count(),
            'incomplete_count' => $riskRows->where('analysis_status', 'data_incomplete')->count(),
        ];
        $classRiskAlerts = $this->riskScoringService->groupAlertsByClassroom($riskRows);

        // AHP Summary
        $evaluators = AhpEvaluator::query()->with('currentAssessment')->orderBy('id')->get();
        $ahpStatus = $this->ahpWeightResolver->getStatusForRiskScoring();

        return [
            'overview' => [
                'units_count' => $allUnits->count(),
                'active_students_count' => $activeStudentsCount,
                'teachers_count' => $teachersCount,
                'classrooms_count' => $classroomsCount,
                'alumni_count' => $alumniCount,
                'legalization_count' => $legalizationCount,
                'tracer_responses_count' => $tracerResponseCount,
                'active_year_name' => $selectedYear?->name ?? '-',
                'active_semester_name' => $selectedSemesterId > 0
                    ? ($selectedYear?->semesters->firstWhere('id', $selectedSemesterId)?->name ?? '-')
                    : '-',
            ],
            'academicSummary' => [
                'grades' => $gradeSummary,
                'attendance' => $attendanceSummary,
            ],
            'charts' => [
                'students_by_level' => $studentsByLevel,
                'students_by_unit' => $allUnits->whereIn('id', $unitScopeIds)->map(fn (EducationUnit $u): array => [
                    'code' => $u->code,
                    'name' => $u->name,
                    'students_count' => $u->students_count,
                ])->values(),
                'students_by_class' => $studentsByClass,
            ],
            'riskSummary' => $riskSummary,
            'classRiskAlerts' => $classRiskAlerts,
            'ahpSummary' => [
                'evaluators' => $evaluators->map(fn (AhpEvaluator $ev): array => [
                    'id' => $ev->id,
                    'title' => $ev->title,
                    'school_level' => $ev->school_level,
                    'has_assessment' => $ev->currentAssessment !== null,
                    'is_consistent' => $ev->currentAssessment?->is_consistent,
                    'consistency_ratio' => $ev->currentAssessment?->consistency_ratio,
                    'assessment_date' => $ev->currentAssessment?->assessment_date?->format('Y-m-d'),
                    'updated_at' => $ev->currentAssessment?->updated_at?->toDateTimeString(),
                ])->values(),
                'final_status' => $ahpStatus,
            ],
            'corePlatformStatus' => $this->corePlatformService->getIntegrationStatus(),
            'filterOptions' => [
                'units' => $allUnits,
                'levels' => $allUnits->pluck('level')->unique()->values(),
                'academicYears' => $academicYears,
            ],
            'filters' => [
                'education_unit_id' => $unitFilter,
                'level' => $levelFilter,
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
            ],
        ];
    }

    /**
     * Ringkasan khusus unit Admin Sekolah.
     *
     * @return array<string, mixed>
     */
    public function forAdminSekolah(EducationUnit $unit, Request $request): array
    {
        $isLive = $this->mdmRepository->isLiveMode();

        $academicYears = $isLive
            ? $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $y->education_unit_id === null || (int) $y->education_unit_id === (int) $unit->id)
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values()
            : AcademicYear::query()
                ->with('semesters:id,academic_year_id,type,name,is_active')
                ->where(fn ($q) => $q->whereNull('education_unit_id')->orWhere('education_unit_id', $unit->id))
                ->orderByDesc('is_active')
                ->orderByDesc('name')
                ->get(['id', 'education_unit_id', 'name', 'is_active']);

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        if ($isLive) {
            $activeStudentsCount = $this->mdmRepository->students()
                ->where('education_unit_id', (int) $unit->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->count();
            $subjectsCount = $this->mdmRepository->subjects()
                ->where('education_unit_id', (int) $unit->id)
                ->where('is_active', true)
                ->count();
        } else {
            $activeStudentsCount = Student::query()
                ->where('education_unit_id', $unit->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->count();
            $subjectsCount = Subject::query()->where('education_unit_id', $unit->id)->where('is_active', true)->count();
        }

        $gradeAgg = Grade::query()
            ->where('education_unit_id', $unit->id)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
            ->selectRaw('COUNT(*) as total_count, AVG(final_score) as avg_score, SUM(CASE WHEN is_passed = 1 THEN 1 ELSE 0 END) as passed_count')
            ->first();

        $gradesTotal = (int) ($gradeAgg?->total_count ?? 0);

        $attendanceAgg = Attendance::query()
            ->where('education_unit_id', $unit->id)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
            ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir_count', [AttendanceStatus::HADIR->value])
            ->first();

        $attTotal = (int) ($attendanceAgg?->total_count ?? 0);

        if ($isLive) {
            $studentsByClass = $this->mdmRepository->students()
                ->where('education_unit_id', (int) $unit->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->groupBy('classroom_id');

            $classDistribution = $this->mdmRepository->classrooms()
                ->where('education_unit_id', (int) $unit->id)
                ->sortBy('name')
                ->map(fn (Classroom $c): array => [
                    'classroom_name' => $c->name,
                    'students_count' => $studentsByClass->get($c->id, collect())->count(),
                ])
                ->values();
        } else {
            $classDistribution = Classroom::query()
                ->withCount(['students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value)])
                ->where('education_unit_id', $unit->id)
                ->orderBy('name')
                ->get(['id', 'name', 'academic_year'])
                ->map(fn (Classroom $c): array => [
                    'classroom_name' => $c->name,
                    'students_count' => $c->students_count,
                ])
                ->values();
        }

        $riskSummary = null;
        $classRiskAlerts = [];
        if ($unit->has_risk_analysis && EducationUnit::levelSupportsRiskAnalysis($unit->level)) {
            $riskRows = StudentRiskAssessment::query()
                ->with([
                    'student:id,nis,full_name',
                    'educationUnit:id,code,name,level',
                    'classroom:id,name',
                ])
                ->where('education_unit_id', $unit->id)
                ->where('is_current', true)
                ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId))
                ->orderByDesc('risk_score')
                ->get();

            $completed = $riskRows->where('analysis_status', 'completed');
            $riskSummary = [
                'analyzed_count' => $completed->count(),
                'low_count' => $completed->where('risk_category', 'rendah')->count(),
                'medium_count' => $completed->where('risk_category', 'sedang')->count(),
                'high_count' => $completed->where('risk_category', 'tinggi')->count(),
                'incomplete_count' => $riskRows->where('analysis_status', 'data_incomplete')->count(),
            ];
            $classRiskAlerts = $this->riskScoringService->groupAlertsByClassroom($riskRows);
        }

        return [
            'academicSummary' => [
                'active_students_count' => $activeStudentsCount,
                'subjects_count' => $subjectsCount,
                'active_year_name' => $selectedYear?->name ?? '-',
                'active_semester_name' => $selectedSemesterId > 0
                    ? ($selectedYear?->semesters->firstWhere('id', $selectedSemesterId)?->name ?? '-')
                    : '-',
                'grades' => [
                    'total_records' => $gradesTotal,
                    'average_score' => $gradesTotal > 0 ? round((float) $gradeAgg->avg_score, 2) : null,
                    'passed_percentage' => $gradesTotal > 0 ? round(((int) $gradeAgg->passed_count / $gradesTotal) * 100, 1) : null,
                ],
                'attendance' => [
                    'total_records' => $attTotal,
                    'attendance_percentage' => $attTotal > 0 ? round(((int) $attendanceAgg->hadir_count / $attTotal) * 100, 2) : null,
                ],
            ],
            'classDistribution' => $classDistribution,
            'riskSummary' => $riskSummary,
            'classRiskAlerts' => $classRiskAlerts,
            'classRiskAlerts' => $classRiskAlerts,
            'academicYears' => $academicYears,
            'filters' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
            ],
        ];
    }

    /**
     * Ringkasan khusus Guru terbatas pada kelas dan mata pelajaran ampuannya.
     *
     * @return array<string, mixed>
     */
    public function forGuru(User $user): array
    {
        $isLive = $this->mdmRepository->isLiveMode();
        $teacher = $user->resolveTeacher();
        $assignments = $user->resolveTeacherAssignments();
        $classroomIds = $user->assignedClassroomIds();
        $subjectIds = $assignments->pluck('subject_id')->unique()->values()->all();

        $activeSemester = $isLive
            ? $this->mdmRepository->activeSemester()
            : Semester::with('academicYear')->where('is_active', true)->first();

        if ($classroomIds !== []) {
            $studentsCount = $isLive
                ? $this->mdmRepository->students()
                    ->whereIn('classroom_id', $classroomIds)
                    ->where('status', StudentStatus::AKTIF->value)
                    ->count()
                : Student::query()
                    ->whereIn('classroom_id', $classroomIds)
                    ->where('status', StudentStatus::AKTIF->value)
                    ->count();
        } else {
            $studentsCount = 0;
        }

        $gradesCount = ($classroomIds !== [] && $subjectIds !== [])
            ? Grade::query()
                ->whereIn('classroom_id', $classroomIds)
                ->whereIn('subject_id', $subjectIds)
                ->when($activeSemester !== null, fn ($q) => $q->where('semester_id', $activeSemester->id))
                ->count()
            : 0;

        $attAgg = $classroomIds !== []
            ? Attendance::query()
                ->whereIn('classroom_id', $classroomIds)
                ->when($activeSemester !== null, fn ($q) => $q->where('semester_id', $activeSemester->id))
                ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir_count', [AttendanceStatus::HADIR->value])
                ->first()
            : null;
        $attTotal = (int) ($attAgg?->total_count ?? 0);

        $attentionStudents = ($classroomIds !== [] && $subjectIds !== [])
            ? Grade::query()
                ->with(['student:id,nis,full_name', 'classroom:id,name', 'subject:id,name'])
                ->whereIn('classroom_id', $classroomIds)
                ->whereIn('subject_id', $subjectIds)
                ->where('is_passed', false)
                ->when($activeSemester !== null, fn ($q) => $q->where('semester_id', $activeSemester->id))
                ->orderBy('final_score')
                ->limit(8)
                ->get()
                ->map(fn (Grade $g): array => [
                    'student_name' => $g->student?->full_name ?? '-',
                    'nis' => $g->student?->nis ?? '-',
                    'classroom_name' => $g->classroom?->name ?? '-',
                    'subject_name' => $g->subject?->name ?? '-',
                    'final_score' => (float) $g->final_score,
                    'kkm' => (float) $g->kkm_snapshot,
                ])
                ->values()
            : collect();

        $riskSummary = null;
        $classRiskAlerts = [];
        $unit = $teacher?->educationUnit;
        if ($unit !== null && $unit->has_risk_analysis && EducationUnit::levelSupportsRiskAnalysis($unit->level) && $classroomIds !== []) {
            $riskRows = StudentRiskAssessment::query()
                ->with([
                    'student:id,nis,full_name',
                    'educationUnit:id,code,name,level',
                    'classroom:id,name',
                ])
                ->whereIn('classroom_id', $classroomIds)
                ->where('is_current', true)
                ->when($activeSemester !== null, fn ($q) => $q->where('semester_id', $activeSemester->id))
                ->orderByDesc('risk_score')
                ->get();

            $completed = $riskRows->where('analysis_status', 'completed');
            $riskSummary = [
                'analyzed_count' => $completed->count(),
                'low_count' => $completed->where('risk_category', 'rendah')->count(),
                'medium_count' => $completed->where('risk_category', 'sedang')->count(),
                'high_count' => $completed->where('risk_category', 'tinggi')->count(),
                'incomplete_count' => $riskRows->where('analysis_status', 'data_incomplete')->count(),
            ];
            $classRiskAlerts = $this->riskScoringService->groupAlertsByClassroom($riskRows);
        }

        return [
            'activePeriodLabel' => $activeSemester
                ? "{$activeSemester->academicYear?->name} — {$activeSemester->name}"
                : 'Belum ada semester aktif',
            'classroomsCount' => count($classroomIds),
            'studentsCount' => $studentsCount,
            'gradedCount' => $gradesCount,
            'attendancePercentage' => $attTotal > 0 ? round(((int) $attAgg->hadir_count / $attTotal) * 100, 2) : null,
            'attentionStudents' => $attentionStudents,
            'riskSummary' => $riskSummary,
            'classRiskAlerts' => $classRiskAlerts,
        ];
    }

    /**
     * Ringkasan akademik pribadi khusus untuk role Siswa.
     *
     * @return array<string, mixed>
     */
    public function forSiswa(?Student $student): array
    {
        if ($student === null) {
            return [
                'activePeriodLabel' => '-',
                'gradeSummary' => null,
                'attendanceSummary' => null,
                'semesterProgress' => [],
                'subjectsCount' => 0,
                'recentGrades' => [],
            ];
        }

        $isLive = $this->mdmRepository->isLiveMode();
        $activeYear = $isLive
            ? $this->mdmRepository->activeAcademicYear()
            : AcademicYear::query()
                ->with('semesters')
                ->where(fn ($q) => $q->whereNull('education_unit_id')->orWhere('education_unit_id', $student->education_unit_id))
                ->orderByDesc('is_active')
                ->orderByDesc('name')
                ->first();

        $activeSemester = $activeYear?->semesters->firstWhere('is_active', true) ?? $activeYear?->semesters->first();

        $gradeSummary = null;
        $attendanceSummary = null;

        if ($activeYear !== null && $activeSemester !== null) {
            $gradeSummary = $this->gradeService->calculateStudentSemesterSummary($student, $activeYear->id, $activeSemester->id);
            $attendanceSummary = $this->attendanceService->calculateStudentSemesterSummary($student, $activeYear->id, $activeSemester->id);
        }

        $semesterProgress = Grade::query()
            ->with(['academicYear:id,name', 'semester:id,name'])
            ->where('student_id', $student->id)
            ->get()
            ->groupBy(fn (Grade $g) => "{$g->academic_year_id}_{$g->semester_id}")
            ->map(function ($rows): array {
                $first = $rows->first();

                return [
                    'period' => trim(($first->academicYear?->name ?? '').' '.($first->semester?->name ?? '')),
                    'average_score' => round((float) $rows->avg('final_score'), 2),
                    'subjects_count' => $rows->count(),
                ];
            })
            ->values();

        $subjectsCount = $isLive
            ? $this->mdmRepository->subjects()
                ->where('education_unit_id', (int) $student->education_unit_id)
                ->where('is_active', true)
                ->count()
            : Subject::query()
                ->where('education_unit_id', $student->education_unit_id)
                ->where('is_active', true)
                ->count();

        $recentGrades = Grade::query()
            ->with(['subject:id,code,name', 'semester:id,name'])
            ->where('student_id', $student->id)
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        return [
            'activePeriodLabel' => ($activeYear && $activeSemester)
                ? "{$activeYear->name} — {$activeSemester->name}"
                : 'Belum ada semester aktif',
            'gradeSummary' => $gradeSummary ? [
                'graded_count' => $gradeSummary['graded_count'],
                'expected_subjects_count' => $gradeSummary['expected_subjects_count'],
                'average_score' => $gradeSummary['average_score'],
                'passed_count' => $gradeSummary['passed_count'],
            ] : null,
            'attendanceSummary' => $attendanceSummary ? [
                'hadir_count' => $attendanceSummary['hadir_count'],
                'valid_days_count' => $attendanceSummary['valid_days_count'],
                'attendance_percentage' => $attendanceSummary['attendance_percentage'],
            ] : null,
            'semesterProgress' => $semesterProgress,
            'subjectsCount' => $subjectsCount,
            'recentGrades' => $recentGrades,
        ];
    }
}
