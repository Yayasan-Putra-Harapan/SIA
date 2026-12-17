<?php

namespace App\Http\Controllers\Ahp;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ahp\StoreAhpAssessmentRequest;
use App\Models\AcademicYear;
use App\Models\AhpAssessment;
use App\Models\AhpCriterion;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\AhpPairwiseComparison;
use App\Models\AhpPriorityWeight;
use App\Models\EducationUnit;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Services\AhpCalculationService;
use App\Services\AhpWeightResolverService;
use App\Services\MasterData\MdmRepository;
use App\Services\RiskScoringService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AhpController extends Controller
{
    public function __construct(
        private readonly AhpCalculationService $calculationService,
        private readonly AhpWeightResolverService $weightResolverService,
        private readonly RiskScoringService $riskScoringService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AhpEvaluator::class);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);

        $criteria = AhpCriterion::query()->orderBy('sort_order')->get();

        $evaluators = AhpEvaluator::query()
            ->with([
                'educationUnit:id,code,name,level',
                'currentAssessment.priorityWeights',
                'currentAssessment.comparisons',
                'currentAssessment.createdByUser:id,name',
                'assessments.priorityWeights',
                'assessments.comparisons',
                'assessments.createdByUser:id,name',
            ])
            ->withCount('assessments')
            ->orderBy('id')
            ->get()
            ->filter(fn (AhpEvaluator $evaluator): bool => $user->can('viewEvaluator', $evaluator))
            ->values();

        $finalConfigurations = AhpFinalConfiguration::query()
            ->with('configuredByUser:id,name')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);
        $units = $this->eligibleUnitsList($user, $isFoundationAdmin);
        [$selectedYearId, $selectedSemesterId] = $this->resolveSelectedPeriod($request, $academicYears);
        $unitFilter = (string) $request->string('education_unit_id', 'all');
        $filterMode = (string) $request->string('filter_mode', 'declining');
        if (! in_array($filterMode, ['declining', 'all'], true)) {
            $filterMode = 'declining';
        }

        $recapData = $this->buildSemesterRecapData(
            $user,
            $isFoundationAdmin,
            $academicYears,
            $selectedYearId,
            $selectedSemesterId,
            $unitFilter,
            $filterMode
        );

        return Inertia::render('ahp/index', [
            'criteria' => $criteria,
            'evaluators' => $evaluators,
            'finalConfigurations' => $finalConfigurations,
            'riskScoringStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'normalizationConfig' => $this->riskScoringService->resolveActiveNormalizationConfig(),
            'academicYears' => $academicYears,
            'units' => $units,
            'semesterFilters' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'education_unit_id' => $unitFilter,
                'filter_mode' => $filterMode,
                'tab' => (string) $request->string('tab', ''),
            ],
            'semesterSummaries' => $recapData['summaries'],
            'semesterDeclineRecords' => $recapData['records'],
            'canManage' => $isFoundationAdmin,
        ]);
    }

    public function syncSemesterRisk(Request $request): RedirectResponse
    {
        $this->authorize('manage', AhpEvaluator::class);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'semester_id' => ['required', 'integer', 'min:1'],
            'education_unit_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $academicYearId = (int) $validated['academic_year_id'];
        $semesterId = (int) $validated['semester_id'];
        $unitId = ! empty($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null;

        $eligibleLevels = EducationUnit::riskAnalysisLevels();
        if ($this->mdmRepository->isLiveMode()) {
            $targetStudents = $this->mdmRepository->students()
                ->filter(fn (Student $s): bool => $s->status === StudentStatus::AKTIF->value
                    && $s->educationUnit !== null
                    && in_array(strtolower((string) $s->educationUnit->level), $eligibleLevels, true))
                ->when($unitId !== null, fn (Collection $col) => $col->where('education_unit_id', $unitId))
                ->values();
        } else {
            $targetStudents = Student::query()
                ->with(['educationUnit', 'classroom'])
                ->where('status', StudentStatus::AKTIF->value)
                ->whereHas('educationUnit', fn ($q) => $q->whereIn('level', $eligibleLevels))
                ->when($unitId !== null, fn ($q) => $q->where('education_unit_id', $unitId))
                ->get();
        }

        try {
            $run = $this->riskScoringService->executeAnalysis(
                $targetStudents,
                $academicYearId,
                $semesterId,
                $request->user(),
                [
                    'scope_type' => $unitId !== null ? 'unit' : 'foundation',
                    'education_unit_id' => $unitId,
                ]
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('ahp.index', [
                'tab' => 'recap',
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
                'education_unit_id' => $unitId !== null ? (string) $unitId : 'all',
            ])
            ->with(
                'success',
                "Hasil AHP berhasil dihitung & disimpan ke rekap semester: {$run->completed_count} siswa selesai dianalisis ({$run->incomplete_count} data belum lengkap)."
            );
    }

    public function input(Request $request, AhpEvaluator $evaluator): Response
    {
        $this->authorize('manage', AhpEvaluator::class);

        $criteria = AhpCriterion::query()->orderBy('sort_order')->get();
        $evaluator->load([
            'educationUnit:id,code,name,level',
            'currentAssessment.comparisons',
        ]);

        $current = $evaluator->currentAssessment;
        $initialPairs = [];

        if ($current !== null) {
            foreach ($current->comparisons as $pair) {
                $initialPairs["{$pair->row_criterion_code}_{$pair->col_criterion_code}"] = [
                    'row_criterion_code' => $pair->row_criterion_code,
                    'col_criterion_code' => $pair->col_criterion_code,
                    'preferred_side' => $pair->preferred_side,
                    'saaty_scale' => $pair->saaty_scale,
                ];
            }
        }

        return Inertia::render('ahp/input', [
            'evaluator' => $evaluator,
            'criteria' => $criteria,
            'requiredPairs' => AhpCalculationService::REQUIRED_PAIRS,
            'saatyScale' => AhpCalculationService::saatyScaleDescriptions(),
            'currentAssessment' => $current,
            'initialPairs' => $initialPairs,
        ]);
    }

    public function store(StoreAhpAssessmentRequest $request, AhpEvaluator $evaluator): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        $built = $this->calculationService->buildMatrixFromComparisons($validated['comparisons']);
        $calculated = $this->calculationService->calculateFromMatrix($built['matrix']);

        $assessment = DB::transaction(function () use ($evaluator, $validated, $built, $calculated, $user): AhpAssessment {
            $nextVersion = ((int) AhpAssessment::query()
                ->where('ahp_evaluator_id', $evaluator->id)
                ->max('version_number')) + 1;

            // Nonaktifkan penanda current versi lama tanpa menghapus riwayat penilaian sebelumnya
            AhpAssessment::query()
                ->where('ahp_evaluator_id', $evaluator->id)
                ->where('is_current', true)
                ->update(['is_current' => false]);

            if (! empty($validated['evaluator_name'])) {
                $evaluator->update([
                    'evaluator_name' => trim((string) $validated['evaluator_name']),
                ]);
            }

            $record = AhpAssessment::create([
                'ahp_evaluator_id' => $evaluator->id,
                'version_number' => $nextVersion,
                'assessment_date' => $validated['assessment_date'],
                'evaluator_name_snapshot' => ! empty($validated['evaluator_name'])
                    ? trim((string) $validated['evaluator_name'])
                    : $evaluator->evaluator_name,
                'notes' => $validated['notes'] ?? null,
                'is_test_data' => (bool) ($validated['is_test_data'] ?? false),
                'is_current' => true,
                'lambda_max' => $calculated['lambda_max'],
                'consistency_index' => $calculated['consistency_index'],
                'random_index' => $calculated['random_index'],
                'consistency_ratio' => $calculated['consistency_ratio'],
                'is_consistent' => $calculated['is_consistent'],
                'matrix_snapshot' => $calculated['matrix'],
                'column_sums_snapshot' => $calculated['column_sums'],
                'normalized_snapshot' => $calculated['normalized_matrix'],
                'weights_snapshot' => $calculated['weights_by_code'],
                'created_by' => $user->id,
            ]);

            foreach ($built['pairs'] as $pair) {
                AhpPairwiseComparison::create([
                    'ahp_assessment_id' => $record->id,
                    ...$pair,
                ]);
            }

            foreach (AhpCalculationService::CRITERIA_CODES as $idx => $code) {
                $weightInfo = $calculated['weights_by_code'][$code];
                AhpPriorityWeight::create([
                    'ahp_assessment_id' => $record->id,
                    'criterion_code' => $code,
                    'weight' => $weightInfo['weight'],
                    'percentage' => $weightInfo['percentage'],
                    'sort_order' => $idx + 1,
                ]);
            }

            return $record;
        });

        // Jika konfigurasi bobot akhir sudah aktif (adopted), perbarui otomatis memakai Geometric Mean saat penilaian konsisten disimpan.
        if ($assessment->is_consistent && ! $assessment->is_test_data) {
            $activeFinal = AhpFinalConfiguration::query()->latest('id')->first();
            if ($activeFinal !== null && $activeFinal->status === 'adopted') {
                $consistentAssessments = AhpEvaluator::query()
                    ->with('currentAssessment.priorityWeights')
                    ->get()
                    ->pluck('currentAssessment')
                    ->filter(fn ($a): bool => $a !== null && $a->is_consistent && ! $a->is_test_data)
                    ->values();

                if ($consistentAssessments->isNotEmpty()) {
                    $combined = [];
                    $cnt = $consistentAssessments->count();
                    foreach (AhpCalculationService::CRITERIA_CODES as $cCode) {
                        $product = 1.0;
                        foreach ($consistentAssessments as $assess) {
                            $w = (float) ($assess->priorityWeights->firstWhere('criterion_code', $cCode)?->weight ?? 0.0);
                            $product *= max($w, 1e-12);
                        }
                        $combined[$cCode] = $product ** (1.0 / $cnt);
                    }
                    $sum = array_sum($combined);
                    if ($sum > 0.0) {
                        foreach ($combined as $cCode => $val) {
                            $combined[$cCode] = $val / $sum;
                        }
                    }

                    AhpFinalConfiguration::create([
                        'status' => 'adopted',
                        'combination_method' => 'geometric_mean',
                        'source_assessment_ids' => $consistentAssessments->pluck('id')->all(),
                        'adopted_weights' => $combined,
                        'methodology_notes' => 'Diperbarui otomatis menggunakan Geometric Mean setelah pembaruan penilaian ' . $evaluator->title . '.',
                        'configured_by' => $user->id,
                        'configured_at' => now(),
                    ]);
                }
            }
        }

        $crFormatted = number_format($assessment->consistency_ratio, 4);
        $flashKey = $assessment->is_consistent ? 'success' : 'error';
        $flashMessage = $assessment->is_consistent
            ? "Perhitungan AHP versi {$assessment->version_number} untuk {$evaluator->title} berhasil disimpan (CR = {$crFormatted}, Konsisten)."
            : "Perhitungan AHP versi {$assessment->version_number} disimpan, tetapi BELUM KONSISTEN (CR = {$crFormatted} > 0,10). Penilaian ini tidak ditandai siap untuk Risk Scoring; silakan tinjau ulang perbandingan.";

        return redirect()
            ->route('ahp.results', ['evaluator' => $evaluator->id, 'assessment_id' => $assessment->id])
            ->with($flashKey, $flashMessage);
    }

    public function matrix(Request $request, AhpEvaluator $evaluator): Response
    {
        $this->authorize('viewEvaluator', $evaluator);

        $assessment = $this->resolveAssessment($evaluator, $request->integer('assessment_id'));

        return Inertia::render('ahp/matrix', [
            'evaluator' => $evaluator->load('educationUnit:id,code,name,level'),
            'criteria' => AhpCriterion::query()->orderBy('sort_order')->get(),
            'assessment' => $assessment,
            'canManage' => $request->user()->can('manage', AhpEvaluator::class),
        ]);
    }

    public function results(Request $request, AhpEvaluator $evaluator): Response
    {
        $this->authorize('viewEvaluator', $evaluator);

        $assessment = $this->resolveAssessment($evaluator, $request->integer('assessment_id'));
        $calculationDetail = $assessment !== null
            ? $this->calculationService->calculateFromMatrix($assessment->matrix_snapshot)
            : null;

        return Inertia::render('ahp/results', [
            'evaluator' => $evaluator->load('educationUnit:id,code,name,level'),
            'criteria' => AhpCriterion::query()->orderBy('sort_order')->get(),
            'assessment' => $assessment,
            'calculationDetail' => $calculationDetail,
            'canManage' => $request->user()->can('manage', AhpEvaluator::class),
        ]);
    }

    public function history(Request $request, AhpEvaluator $evaluator): Response
    {
        $this->authorize('viewEvaluator', $evaluator);

        $assessments = AhpAssessment::query()
            ->with(['createdByUser:id,name', 'priorityWeights'])
            ->where('ahp_evaluator_id', $evaluator->id)
            ->orderByDesc('version_number')
            ->get();

        return Inertia::render('ahp/history', [
            'evaluator' => $evaluator->load('educationUnit:id,code,name,level'),
            'criteria' => AhpCriterion::query()->orderBy('sort_order')->get(),
            'assessments' => $assessments,
            'canManage' => $request->user()->can('manage', AhpEvaluator::class),
        ]);
    }

    public function recap(Request $request): Response
    {
        $this->authorize('viewAny', AhpEvaluator::class);

        $user = $request->user();
        $isFoundationAdmin = $user->hasRole(UserRole::ADMIN_YAYASAN);

        $criteria = AhpCriterion::query()->orderBy('sort_order')->get();
        $evaluators = AhpEvaluator::query()
            ->with([
                'educationUnit:id,code,name,level',
                'currentAssessment.priorityWeights',
                'currentAssessment.createdByUser:id,name',
            ])
            ->orderBy('id')
            ->get()
            ->filter(fn (AhpEvaluator $evaluator): bool => $user->can('viewEvaluator', $evaluator))
            ->values();

        return Inertia::render('ahp/recap', [
            'criteria' => $criteria,
            'evaluators' => $evaluators,
            'riskScoringStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManage' => $user->can('manage', AhpEvaluator::class),
        ]);
    }

    public function updateCriterion(Request $request, AhpCriterion $criterion): RedirectResponse
    {
        $this->authorize('manage', AhpEvaluator::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'name.required' => 'Nama kriteria wajib diisi.',
            'description.required' => 'Deskripsi kriteria wajib diisi.',
        ]);

        $criterion->update([
            'name' => trim($validated['name']),
            'description' => trim($validated['description']),
        ]);

        return back()->with('success', "Kriteria {$criterion->code} berhasil diperbarui.");
    }

    private function resolveAssessment(AhpEvaluator $evaluator, int $assessmentId): ?AhpAssessment
    {
        $query = AhpAssessment::query()
            ->with(['comparisons', 'priorityWeights', 'createdByUser:id,name'])
            ->where('ahp_evaluator_id', $evaluator->id);

        if ($assessmentId > 0) {
            return $query->whereKey($assessmentId)->firstOrFail();
        }

        return $query->where('is_current', true)->orderByDesc('version_number')->first();
    }

    private function scopedAcademicYears($user, bool $isFoundationAdmin): Collection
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

    private function eligibleUnitsList($user, bool $isFoundationAdmin): Collection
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

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveSelectedPeriod(Request $request, Collection $academicYears): array
    {
        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        return [$selectedYearId, $selectedSemesterId];
    }

    /**
     * @return array{summaries: list<array<string, mixed>>, records: list<array<string, mixed>>}
     */
    private function buildSemesterRecapData(
        $user,
        bool $isFoundationAdmin,
        Collection $academicYears,
        int $selectedYearId,
        int $selectedSemesterId,
        string $unitFilter,
        string $filterMode
    ): array {
        $yearMap = $academicYears->keyBy('id');
        $semesterMap = $academicYears->flatMap(fn (AcademicYear $y) => $y->semesters)->keyBy('id');

        $baseQuery = StudentRiskAssessment::query()->where('is_current', true);
        if (! $isFoundationAdmin) {
            $baseQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($unitFilter !== '' && $unitFilter !== 'all') {
            $baseQuery->where('education_unit_id', (int) $unitFilter);
        }

        $allCurrent = (clone $baseQuery)
            ->get([
                'id',
                'academic_year_id',
                'semester_id',
                'analysis_status',
                'risk_category',
                'c1_value',
                'c2_value',
                'w1_value',
                'w2_value',
                'w3_value',
                'w4_value',
                'analyzed_at',
            ]);

        $summaries = $allCurrent
            ->groupBy(fn (StudentRiskAssessment $r): string => "{$r->academic_year_id}_{$r->semester_id}")
            ->map(function (Collection $rows) use ($yearMap, $semesterMap): array {
                /** @var StudentRiskAssessment $first */
                $first = $rows->first();
                $completed = $rows->where('analysis_status', 'completed');
                $declinedCount = $completed->filter(fn (StudentRiskAssessment $r): bool => ($r->c2_value ?? 0.0) > 0)->count();
                $latest = $rows->sortByDesc('analyzed_at')->first();
                $yearObj = $yearMap->get($first->academic_year_id);
                $semObj = $semesterMap->get($first->semester_id);

                return [
                    'academic_year_id' => $first->academic_year_id,
                    'semester_id' => $first->semester_id,
                    'academic_year_name' => $yearObj?->name ?? (string) $first->academic_year_id,
                    'semester_name' => $semObj?->name ?? "Semester #{$first->semester_id}",
                    'total_students' => $rows->count(),
                    'completed_count' => $completed->count(),
                    'declined_count' => $declinedCount,
                    'high_count' => $completed->where('risk_category', 'tinggi')->count(),
                    'medium_count' => $completed->where('risk_category', 'sedang')->count(),
                    'low_count' => $completed->where('risk_category', 'rendah')->count(),
                    'incomplete_count' => $rows->where('analysis_status', 'data_incomplete')->count(),
                    'weights' => $latest?->w1_value !== null ? [
                        'C1' => round((float) $latest->w1_value * 100, 1),
                        'C2' => round((float) $latest->w2_value * 100, 1),
                        'C3' => round((float) $latest->w3_value * 100, 1),
                        'C4' => round((float) $latest->w4_value * 100, 1),
                    ] : null,
                    'last_analyzed_at' => $latest?->analyzed_at?->format('d M Y H:i'),
                ];
            })
            ->sortByDesc(fn (array $s): string => sprintf('%06d-%06d', $s['academic_year_id'], $s['semester_id']))
            ->values()
            ->all();

        $recordsQuery = StudentRiskAssessment::query()
            ->with([
                'student:id,nis,full_name',
                'educationUnit:id,code,name,level',
                'classroom:id,name',
                'previousSemester:id,name',
            ])
            ->where('is_current', true)
            ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($selectedSemesterId > 0, fn ($q) => $q->where('semester_id', $selectedSemesterId));

        if (! $isFoundationAdmin) {
            $recordsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($unitFilter !== '' && $unitFilter !== 'all') {
            $recordsQuery->where('education_unit_id', (int) $unitFilter);
        }

        $rows = $recordsQuery
            ->orderByDesc('risk_score')
            ->orderByDesc('c2_value')
            ->orderBy('id')
            ->get();

        if ($filterMode === 'declining') {
            $rows = $rows->filter(function (StudentRiskAssessment $r): bool {
                return ($r->c2_value !== null && $r->c2_value > 0)
                    || in_array($r->risk_category, ['tinggi', 'sedang'], true);
            })->values();
        }

        $records = $rows->map(fn (StudentRiskAssessment $r): array => [
            'id' => $r->id,
            'student_id' => $r->student_id,
            'student_name' => $r->student?->full_name ?? "Siswa #{$r->student_id}",
            'nis' => $r->student?->nis ?? '-',
            'unit_code' => $r->educationUnit?->code ?? '-',
            'classroom_name' => $r->classroom?->name ?? '-',
            'c1_value' => $r->c1_value,
            'c2_value' => $r->c2_value,
            'c3_value' => $r->c3_value,
            'c4_value' => $r->c4_value,
            'risk_score' => $r->risk_score,
            'risk_category' => $r->risk_category,
            'analysis_status' => $r->analysis_status,
            'previous_semester_name' => $r->previousSemester?->name,
            'analyzed_at' => $r->analyzed_at?->format('d M Y H:i'),
        ])->values()->all();

        return [
            'summaries' => $summaries,
            'records' => $records,
        ];
    }
}
