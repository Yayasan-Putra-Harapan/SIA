<?php

namespace App\Http\Controllers\Ahp;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ahp\StoreAhpAssessmentRequest;
use App\Models\AhpAssessment;
use App\Models\AhpCriterion;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\AhpPairwiseComparison;
use App\Models\AhpPriorityWeight;
use App\Services\AhpCalculationService;
use App\Services\AhpWeightResolverService;
use App\Services\RiskScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AhpController extends Controller
{
    public function __construct(
        private readonly AhpCalculationService $calculationService,
        private readonly AhpWeightResolverService $weightResolverService,
        private readonly RiskScoringService $riskScoringService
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
                'currentAssessment.createdByUser:id,name',
            ])
            ->withCount('assessments')
            ->orderBy('id')
            ->get()
            ->filter(fn (AhpEvaluator $evaluator): bool => $user->can('viewEvaluator', $evaluator))
            ->values();

        return Inertia::render('ahp/index', [
            'criteria' => $criteria,
            'evaluators' => $evaluators,
            'riskScoringStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'normalizationConfig' => $this->riskScoringService->resolveActiveNormalizationConfig(),
            'canManage' => $isFoundationAdmin,
        ]);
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
}
