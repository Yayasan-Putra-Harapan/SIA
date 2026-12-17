<?php

namespace App\Http\Controllers\RiskScoring;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\RiskScoring\ExecuteRiskAnalysisRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\RiskAnalysisRun;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Services\AhpWeightResolverService;
use App\Services\MasterData\MdmRepository;
use App\Services\RiskScoringService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RiskScoringController extends Controller
{
    public function __construct(
        private readonly RiskScoringService $riskService,
        private readonly AhpWeightResolverService $weightResolverService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function dashboard(Request $request): Response
    {
        $this->authorize('viewAny', StudentRiskAssessment::class);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);
        $isGuru = $user->hasRole(UserRole::GURU);

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);
        [$selectedYearId, $selectedSemesterId] = $this->resolveSelectedPeriod($request, $academicYears);

        $units = $this->eligibleUnitsList($user, $isFoundationAdmin);
        $classrooms = $this->scopedClassroomsList($user, $isFoundationAdmin, $isGuru);

        $unitFilter = (string) $request->string('education_unit_id', 'all');
        $classroomFilter = (string) $request->string('classroom_id', 'all');
        $categoryFilter = (string) $request->string('risk_category', 'all');

        $query = StudentRiskAssessment::query()
            ->with([
                'student:id,nis,nisn,full_name,status',
                'educationUnit:id,code,name,level',
                'classroom:id,name,academic_year',
                'academicYear:id,name',
                'semester:id,type,name',
                'run:id,normalization_snapshot',
            ])
            ->where('is_current', true);

        if ($selectedYearId > 0) {
            $query->where('academic_year_id', $selectedYearId);
        }
        if ($selectedSemesterId > 0) {
            $query->where('semester_id', $selectedSemesterId);
        }

        $this->applyRoleScope($query, $user, $isFoundationAdmin, $isGuru);

        if ($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all') {
            $query->where('education_unit_id', (int) $unitFilter);
        }
        if ($classroomFilter !== '' && $classroomFilter !== 'all') {
            $query->where('classroom_id', (int) $classroomFilter);
        }

        $allCurrent = (clone $query)->orderByDesc('risk_score')->orderBy('id')->get();

        $completedAssessments = $allCurrent->where('analysis_status', 'completed')->values();
        $incompleteCount = $allCurrent->where('analysis_status', 'data_incomplete')->count();

        $summary = [
            'analyzed_count' => $completedAssessments->count(),
            'low_count' => $completedAssessments->where('risk_category', 'rendah')->count(),
            'medium_count' => $completedAssessments->where('risk_category', 'sedang')->count(),
            'high_count' => $completedAssessments->where('risk_category', 'tinggi')->count(),
            'incomplete_count' => $incompleteCount,
        ];

        $unitDistribution = $completedAssessments
            ->groupBy('education_unit_id')
            ->map(function ($rows): array {
                $first = $rows->first();

                return [
                    'unit_code' => $first->educationUnit?->code ?? '-',
                    'unit_name' => $first->educationUnit?->name ?? '-',
                    'total' => $rows->count(),
                    'rendah' => $rows->where('risk_category', 'rendah')->count(),
                    'sedang' => $rows->where('risk_category', 'sedang')->count(),
                    'tinggi' => $rows->where('risk_category', 'tinggi')->count(),
                ];
            })
            ->values();

        $classroomDistribution = $completedAssessments
            ->filter(fn ($row): bool => $row->classroom_id !== null)
            ->groupBy('classroom_id')
            ->map(function ($rows): array {
                $first = $rows->first();

                return [
                    'classroom_name' => $first->classroom?->name ?? '-',
                    'unit_code' => $first->educationUnit?->code ?? '-',
                    'total' => $rows->count(),
                    'rendah' => $rows->where('risk_category', 'rendah')->count(),
                    'sedang' => $rows->where('risk_category', 'sedang')->count(),
                    'tinggi' => $rows->where('risk_category', 'tinggi')->count(),
                ];
            })
            ->sortBy('classroom_name')
            ->values();

        $classRiskAlerts = $this->riskService->groupAlertsByClassroom($allCurrent);

        $filteredList = $allCurrent->filter(function (StudentRiskAssessment $row) use ($categoryFilter): bool {
            if ($categoryFilter === '' || $categoryFilter === 'all') {
                return true;
            }
            if ($categoryFilter === 'data_incomplete') {
                return $row->analysis_status === 'data_incomplete';
            }

            return $row->analysis_status === 'completed' && $row->risk_category === $categoryFilter;
        })->values();

        return Inertia::render('risk/dashboard', [
            'academicYears' => $academicYears,
            'units' => $units,
            'classrooms' => $classrooms,
            'filters' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'education_unit_id' => $unitFilter,
                'classroom_id' => $classroomFilter,
                'risk_category' => $categoryFilter,
            ],
            'summary' => $summary,
            'unitDistribution' => $unitDistribution,
            'classroomDistribution' => $classroomDistribution,
            'classRiskAlerts' => $classRiskAlerts,
            'assessments' => $filteredList,
            'ahpStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'normalizationConfig' => $this->riskService->resolveActiveNormalizationConfig(),
            'canRunAnalysis' => $user->can('runAnalysis', [StudentRiskAssessment::class]),
            'canConfigureGlobal' => $user->can('configureGlobal', StudentRiskAssessment::class),
            'isFoundationAdmin' => $isFoundationAdmin,
            'isGuru' => $isGuru,
        ]);
    }

    public function students(Request $request): Response
    {
        $this->authorize('viewAny', StudentRiskAssessment::class);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);
        $isGuru = $user->hasRole(UserRole::GURU);

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);
        [$selectedYearId, $selectedSemesterId] = $this->resolveSelectedPeriod($request, $academicYears);

        $units = $this->eligibleUnitsList($user, $isFoundationAdmin);
        $classrooms = $this->scopedClassroomsList($user, $isFoundationAdmin, $isGuru);

        $eligibleUnitIds = $units->pluck('id')->all();
        $unitFilter = (string) $request->string('education_unit_id', 'all');
        $classroomFilter = (string) $request->string('classroom_id', 'all');
        $statusFilter = (string) $request->string('status', 'all');

        if ($this->mdmRepository->isLiveMode()) {
            $students = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->whereIn('education_unit_id', $eligibleUnitIds !== [] ? $eligibleUnitIds : [0]);

            if ($isGuru) {
                $assignedClassIds = $user->assignedClassroomIds();
                $students = $students->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
            }
            if ($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all') {
                $students = $students->where('education_unit_id', (int) $unitFilter);
            }
            if ($classroomFilter !== '' && $classroomFilter !== 'all') {
                $students = $students->where('classroom_id', (int) $classroomFilter);
            }
            $students = $students->sortBy('full_name')->values();
        } else {
            $studentsQuery = Student::query()
                ->with(['educationUnit:id,code,name,level', 'classroom:id,name,academic_year'])
                ->where('status', StudentStatus::AKTIF->value)
                ->whereIn('education_unit_id', $eligibleUnitIds !== [] ? $eligibleUnitIds : [0])
                ->orderBy('full_name');

            if ($isGuru) {
                $assignedClassIds = $user->assignedClassroomIds();
                $studentsQuery->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
            }

            if ($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all') {
                $studentsQuery->where('education_unit_id', (int) $unitFilter);
            }
            if ($classroomFilter !== '' && $classroomFilter !== 'all') {
                $studentsQuery->where('classroom_id', (int) $classroomFilter);
            }

            $students = $studentsQuery->get(['id', 'education_unit_id', 'classroom_id', 'nis', 'nisn', 'full_name', 'status']);
        }
        $studentIds = $students->pluck('id')->all();

        $assessmentsByStudent = StudentRiskAssessment::query()
            ->whereIn('student_id', $studentIds !== [] ? $studentIds : [0])
            ->where('academic_year_id', $selectedYearId)
            ->where('semester_id', $selectedSemesterId)
            ->where('is_current', true)
            ->get()
            ->keyBy('student_id');

        $rows = $students->map(function (Student $student) use ($assessmentsByStudent): array {
            /** @var StudentRiskAssessment|null $assess */
            $assess = $assessmentsByStudent->get($student->id);
            $status = $assess === null ? 'not_analyzed' : $assess->analysis_status;

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'full_name' => $student->full_name,
                'unit_code' => $student->educationUnit?->code,
                'unit_level' => $student->educationUnit?->level,
                'classroom_id' => $student->classroom_id,
                'classroom_name' => $student->classroom?->name,
                'analysis_status' => $status,
                'assessment_id' => $assess?->id,
                'risk_score' => $assess?->risk_score,
                'risk_category' => $assess?->risk_category,
                'missing_criteria' => $assess?->missing_criteria ?? [],
                'analyzed_at' => $assess?->analyzed_at?->toDateTimeString(),
            ];
        })->filter(function (array $row) use ($statusFilter): bool {
            if ($statusFilter === '' || $statusFilter === 'all') {
                return true;
            }

            return $row['analysis_status'] === $statusFilter;
        })->values();

        return Inertia::render('risk/students', [
            'academicYears' => $academicYears,
            'units' => $units,
            'classrooms' => $classrooms,
            'rows' => $rows,
            'filters' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'education_unit_id' => $unitFilter,
                'classroom_id' => $classroomFilter,
                'status' => $statusFilter,
            ],
            'canRunAnalysis' => $user->can('runAnalysis', [StudentRiskAssessment::class]),
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function analyzeForm(Request $request): Response
    {
        $this->authorize('runAnalysis', [StudentRiskAssessment::class]);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);
        $isGuru = $user->hasRole(UserRole::GURU);

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);
        [$selectedYearId, $selectedSemesterId] = $this->resolveSelectedPeriod($request, $academicYears);

        $units = $this->eligibleUnitsList($user, $isFoundationAdmin);
        $eligibleUnitIds = $units->pluck('id')->all();
        $assignedClassIds = $isGuru ? $user->assignedClassroomIds() : [];
        $activeYearId = $selectedYearId ?: (int) ($academicYears->firstWhere('is_active', true)?->id ?? 0);

        if ($this->mdmRepository->isLiveMode()) {
            $mdmStudents = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value);
            $studentsByClass = $mdmStudents->groupBy('classroom_id');

            $classrooms = $this->mdmRepository->classrooms()
                ->filter(function (Classroom $c) use ($isGuru, $isFoundationAdmin, $assignedClassIds, $eligibleUnitIds, $user, $activeYearId): bool {
                    if ($activeYearId > 0 && (int) $c->academic_year_id !== $activeYearId) {
                        return false;
                    }
                    if ($isGuru) {
                        return in_array((int) $c->id, $assignedClassIds, true) && (bool) $c->educationUnit?->has_risk_analysis;
                    }
                    if ($isFoundationAdmin) {
                        return in_array((int) $c->education_unit_id, $eligibleUnitIds, true);
                    }

                    return (int) $c->education_unit_id === (int) ($user->education_unit_id ?? 0);
                })
                ->map(function (Classroom $c) use ($studentsByClass): Classroom {
                    $c->setAttribute('students_count', $studentsByClass->get($c->id, collect())->count());

                    return $c;
                })
                ->sortByDesc('students_count')
                ->values();

            $students = $mdmStudents
                ->filter(function (Student $s) use ($isGuru, $assignedClassIds, $eligibleUnitIds): bool {
                    if ($isGuru) {
                        return in_array((int) $s->classroom_id, $assignedClassIds, true) && (bool) $s->educationUnit?->has_risk_analysis;
                    }

                    return in_array((int) $s->education_unit_id, $eligibleUnitIds, true);
                })
                ->sortBy('full_name')
                ->values();
        } else {
            $classrooms = Classroom::query()
                ->when(
                    $isGuru,
                    fn ($q) => $q->whereIn('id', $assignedClassIds !== [] ? $assignedClassIds : [0])
                        ->whereHas('educationUnit', fn ($uq) => $uq->where('has_risk_analysis', true))
                )
                ->when(
                    ! $isGuru && $isFoundationAdmin,
                    fn ($q) => $q->whereIn('education_unit_id', $eligibleUnitIds !== [] ? $eligibleUnitIds : [0])
                )
                ->when(
                    ! $isGuru && ! $isFoundationAdmin,
                    fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0)
                )
                ->when($activeYearId > 0, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->withCount(['students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value)])
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'name', 'academic_year']);

            $students = Student::query()
                ->with(['educationUnit:id,code', 'classroom:id,name'])
                ->where('status', StudentStatus::AKTIF->value)
                ->when(
                    $isGuru,
                    fn ($q) => $q->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0])
                        ->whereHas('educationUnit', fn ($uq) => $uq->where('has_risk_analysis', true))
                )
                ->when(
                    ! $isGuru,
                    fn ($q) => $q->whereIn('education_unit_id', $eligibleUnitIds !== [] ? $eligibleUnitIds : [0])
                )
                ->orderBy('full_name')
                ->get(['id', 'education_unit_id', 'classroom_id', 'nis', 'full_name']);
        }

        $userUnitId = $user->education_unit_id ?? $user->resolveTeacher()?->education_unit_id;
        $previousSemester = $selectedYearId > 0 && $selectedSemesterId > 0
            ? $this->riskService->resolvePreviousSemester(
                $selectedYearId,
                $selectedSemesterId,
                $isFoundationAdmin ? null : $userUnitId
            )
            : null;
        if ($previousSemester !== null && ! $this->mdmRepository->isLiveMode()) {
            $previousSemester->load('academicYear:id,name');
        }

        return Inertia::render('risk/analyze', [
            'academicYears' => $academicYears,
            'units' => $units,
            'classrooms' => $classrooms,
            'students' => $students,
            'defaultPeriod' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
            ],
            'detectedPreviousSemester' => $previousSemester,
            'ahpStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'normalizationConfig' => $this->riskService->resolveActiveNormalizationConfig(),
            'isFoundationAdmin' => $isFoundationAdmin,
            'isGuru' => $isGuru,
            'userUnitId' => $userUnitId,
        ]);
    }

    public function execute(ExecuteRiskAnalysisRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);
        $isGuru = $user->hasRole(UserRole::GURU);
        $assignedClassIds = $isGuru ? $user->assignedClassroomIds() : [];

        $scope = (string) $validated['scope_type'];
        $academicYearId = (int) $validated['academic_year_id'];
        $semesterId = (int) $validated['semester_id'];

        $context = [
            'scope_type' => $scope,
            'previous_semester_id' => ! empty($validated['previous_semester_id'])
                ? (int) $validated['previous_semester_id']
                : null,
            'is_test_data' => (bool) ($validated['is_test_data'] ?? false),
        ];

        if ($this->mdmRepository->isLiveMode()) {
            $eligibleLevels = EducationUnit::riskAnalysisLevels();
            $targetStudents = $this->mdmRepository->students()
                ->filter(fn (Student $s): bool => $s->status === StudentStatus::AKTIF->value
                    && $s->educationUnit !== null
                    && in_array(strtolower((string) $s->educationUnit->level), $eligibleLevels, true));

            if ($isGuru) {
                $targetStudents = $targetStudents->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
            }

            if ($scope === 'student') {
                $student = $this->mdmRepository->findStudent((int) $validated['student_id']) ?? abort(404);
                if ($isGuru && ! in_array((int) $student->classroom_id, $assignedClassIds, true)) {
                    abort(403, 'Anda hanya dapat menganalisis siswa pada kelas yang Anda ampu.');
                }
                $targetStudents = $targetStudents->where('id', (int) $student->id);
                $context['student_id'] = $student->id;
                $context['classroom_id'] = $student->classroom_id;
                $context['education_unit_id'] = $student->education_unit_id;
            } elseif ($scope === 'classroom') {
                $classroom = $this->mdmRepository->findClassroom((int) $validated['classroom_id']) ?? abort(404);
                if ($isGuru && ! in_array((int) $classroom->id, $assignedClassIds, true)) {
                    abort(403, 'Anda hanya dapat menganalisis kelas yang Anda ampu.');
                }
                $targetStudents = $targetStudents->where('classroom_id', (int) $classroom->id);
                $context['classroom_id'] = $classroom->id;
                $context['education_unit_id'] = $classroom->education_unit_id;
            } elseif ($scope === 'teacher_assigned' && $isGuru) {
                $targetStudents = $targetStudents->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
                $context['education_unit_id'] = $user->education_unit_id ?? $user->resolveTeacher()?->education_unit_id;
            } elseif ($scope === 'foundation' && $isFoundationAdmin) {
                // seluruh siswa aktif SD/SMP/SMA
            } elseif ($scope === 'unit' && ! $isGuru) {
                $unitId = $isFoundationAdmin
                    ? (int) $validated['education_unit_id']
                    : (int) ($user->education_unit_id ?? 0);
                $targetStudents = $targetStudents->where('education_unit_id', $unitId);
                $context['education_unit_id'] = $unitId;
            } else {
                abort(403, 'Cakupan analisis tidak diizinkan untuk peran Anda.');
            }

            $targetStudents = $targetStudents->values();
        } else {
            $studentsQuery = Student::query()->with(['educationUnit', 'classroom'])
                ->where('status', StudentStatus::AKTIF->value)
                ->whereHas('educationUnit', fn ($q) => $q->whereIn('level', EducationUnit::riskAnalysisLevels()));

            if ($isGuru) {
                $studentsQuery->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
            }

            if ($scope === 'student') {
                $student = Student::with('educationUnit')->findOrFail((int) $validated['student_id']);
                if ($isGuru && ! in_array((int) $student->classroom_id, $assignedClassIds, true)) {
                    abort(403, 'Anda hanya dapat menganalisis siswa pada kelas yang Anda ampu.');
                }
                $studentsQuery->whereKey($student->id);
                $context['student_id'] = $student->id;
                $context['classroom_id'] = $student->classroom_id;
                $context['education_unit_id'] = $student->education_unit_id;
            } elseif ($scope === 'classroom') {
                $classroom = Classroom::with('educationUnit')->findOrFail((int) $validated['classroom_id']);
                if ($isGuru && ! in_array((int) $classroom->id, $assignedClassIds, true)) {
                    abort(403, 'Anda hanya dapat menganalisis kelas yang Anda ampu.');
                }
                $studentsQuery->where('classroom_id', $classroom->id);
                $context['classroom_id'] = $classroom->id;
                $context['education_unit_id'] = $classroom->education_unit_id;
            } elseif ($scope === 'teacher_assigned' && $isGuru) {
                $studentsQuery->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
                $context['education_unit_id'] = $user->education_unit_id ?? $user->teacher?->education_unit_id;
            } elseif ($scope === 'foundation' && $isFoundationAdmin) {
                // Seluruh siswa aktif SD, SMP, SMA (sudah terfilter di atas)
            } elseif ($scope === 'unit' && ! $isGuru) {
                $unitId = $isFoundationAdmin
                    ? (int) $validated['education_unit_id']
                    : (int) ($user->education_unit_id ?? 0);
                $studentsQuery->where('education_unit_id', $unitId);
                $context['education_unit_id'] = $unitId;
            } else {
                abort(403, 'Cakupan analisis tidak diizinkan untuk peran Anda.');
            }

            $targetStudents = $studentsQuery->get();
        }

        try {
            $run = $this->riskService->executeAnalysis(
                $targetStudents,
                $academicYearId,
                $semesterId,
                $user,
                $context
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('risk.dashboard', [
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
            ])
            ->with(
                'success',
                "Analisis Risk Scoring selesai: {$run->completed_count} siswa berhasil dianalisis, {$run->incomplete_count} siswa berstatus Data Belum Lengkap."
            );
    }

    public function show(Request $request, StudentRiskAssessment $assessment): Response
    {
        $this->authorize('viewAssessment', $assessment);

        $assessment->load([
            'student:id,nis,nisn,full_name,status',
            'educationUnit:id,code,name,level',
            'classroom:id,name,academic_year',
            'academicYear:id,name',
            'semester:id,type,name',
            'previousSemester.academicYear:id,name',
            'analyzedByUser:id,name',
            'run',
        ]);

        return Inertia::render('risk/show', [
            'assessment' => $assessment,
            'canRunAnalysis' => $request->user()->can('runAnalysis', [
                StudentRiskAssessment::class,
                $assessment->education_unit_id,
                $assessment->classroom_id,
            ]),
        ]);
    }

    public function calculation(StudentRiskAssessment $assessment): Response
    {
        $this->authorize('viewAssessment', $assessment);

        $assessment->load([
            'student:id,nis,nisn,full_name',
            'educationUnit:id,code,name,level',
            'classroom:id,name,academic_year',
            'academicYear:id,name',
            'semester:id,type,name',
            'previousSemester.academicYear:id,name',
            'run',
        ]);

        return Inertia::render('risk/calculation', [
            'assessment' => $assessment,
        ]);
    }

    public function history(Request $request): Response
    {
        $this->authorize('viewAny', StudentRiskAssessment::class);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);
        $isGuru = $user->hasRole(UserRole::GURU);

        $runsQuery = RiskAnalysisRun::query()
            ->with([
                'educationUnit:id,code,name',
                'classroom:id,name',
                'student:id,full_name,nis',
                'academicYear:id,name',
                'semester:id,name',
                'analyzedByUser:id,name',
            ])
            ->orderByDesc('analyzed_at')
            ->orderByDesc('id');

        if (! $isFoundationAdmin && ! $isGuru) {
            $runsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($isGuru) {
            $assignedClassIds = $user->assignedClassroomIds();
            $runsQuery->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
        }

        $assessmentsQuery = StudentRiskAssessment::query()
            ->with([
                'student:id,nis,full_name',
                'educationUnit:id,code,name',
                'classroom:id,name',
                'academicYear:id,name',
                'semester:id,name',
                'analyzedByUser:id,name',
            ])
            ->orderByDesc('analyzed_at')
            ->orderByDesc('id');

        $this->applyRoleScope($assessmentsQuery, $user, $isFoundationAdmin, $isGuru);

        return Inertia::render('risk/history', [
            'runs' => $runsQuery->limit(30)->get(),
            'assessments' => $assessmentsQuery->paginate(15)->withQueryString(),
        ]);
    }

    private function applyRoleScope($query, $user, bool $isFoundationAdmin, bool $isGuru): void
    {
        if ($isFoundationAdmin) {
            return;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($isGuru) {
            $assignedClassIds = $user->assignedClassroomIds();
            $query->whereIn('classroom_id', $assignedClassIds !== [] ? $assignedClassIds : [0]);
        }
    }

    private function eligibleUnitsList($user, bool $isFoundationAdmin)
    {
        $unitId = $user->education_unit_id ?? $user->resolveTeacher()?->education_unit_id ?? 0;

        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->units()
                ->filter(fn (EducationUnit $u): bool => (bool) $u->has_risk_analysis
                    && ($isFoundationAdmin || (int) $u->id === (int) $unitId))
                ->sortBy('id')
                ->values();
        }

        return EducationUnit::query()
            ->where('has_risk_analysis', true)
            ->when(! $isFoundationAdmin, fn ($q) => $q->whereKey($unitId))
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'level']);
    }

    private function scopedClassroomsList($user, bool $isFoundationAdmin, bool $isGuru)
    {
        if ($this->mdmRepository->isLiveMode()) {
            $assignedIds = $isGuru ? $user->assignedClassroomIds() : [];

            return $this->mdmRepository->classrooms()
                ->filter(function (Classroom $c) use ($isFoundationAdmin, $isGuru, $user, $assignedIds): bool {
                    if (! ($c->educationUnit?->has_risk_analysis)) {
                        return false;
                    }
                    if ($isGuru) {
                        return in_array((int) $c->id, $assignedIds, true);
                    }
                    if (! $isFoundationAdmin) {
                        return (int) $c->education_unit_id === (int) ($user->education_unit_id ?? 0);
                    }

                    return true;
                })
                ->sortBy('name')
                ->values();
        }

        return Classroom::query()
            ->with('educationUnit:id,code,name')
            ->whereHas('educationUnit', fn ($q) => $q->where('has_risk_analysis', true))
            ->when(! $isFoundationAdmin && ! $isGuru, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
            ->when($isGuru, function ($q) use ($user): void {
                $ids = $user->assignedClassroomIds();
                $q->whereIn('id', $ids !== [] ? $ids : [0]);
            })
            ->orderBy('name')
            ->get(['id', 'education_unit_id', 'name', 'academic_year']);
    }

    private function scopedAcademicYears($user, bool $isFoundationAdmin)
    {
        $unitId = $user->education_unit_id ?? $user->resolveTeacher()?->education_unit_id ?? 0;

        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) $unitId)
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();
        }

        return AcademicYear::query()
            ->with('semesters:id,academic_year_id,type,name,is_active')
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where(function ($sub) use ($unitId): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $unitId);
                })
            )
            ->orderByDesc('is_active')
            ->orderByDesc('name')
            ->get(['id', 'education_unit_id', 'name', 'is_active']);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveSelectedPeriod(Request $request, $academicYears): array
    {
        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        return [$selectedYearId, $selectedSemesterId];
    }
}
