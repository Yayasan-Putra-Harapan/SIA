<?php

namespace App\Http\Controllers\RiskScoring;

use App\Http\Controllers\Controller;
use App\Http\Requests\RiskScoring\AdoptAhpWeightsRequest;
use App\Http\Requests\RiskScoring\UpdateNormalizationConfigRequest;
use App\Models\AhpAssessment;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\RiskNormalizationConfig;
use App\Models\StudentRiskAssessment;
use App\Services\AhpCalculationService;
use App\Services\AhpWeightResolverService;
use App\Services\RiskScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RiskConfigurationController extends Controller
{
    public function __construct(
        private readonly RiskScoringService $riskService,
        private readonly AhpWeightResolverService $weightResolverService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('configureGlobal', StudentRiskAssessment::class);

        $evaluators = AhpEvaluator::query()
            ->with(['currentAssessment.priorityWeights'])
            ->orderBy('id')
            ->get();

        return Inertia::render('risk/config', [
            'activeConfig' => $this->riskService->resolveActiveNormalizationConfig(),
            'configHistory' => RiskNormalizationConfig::query()
                ->with('createdByUser:id,name')
                ->orderByDesc('version_number')
                ->get(),
            'ahpStatus' => $this->weightResolverService->getStatusForRiskScoring(),
            'evaluators' => $evaluators,
            'consistentAssessments' => AhpAssessment::query()
                ->with(['evaluator:id,title,school_level', 'priorityWeights'])
                ->where('is_consistent', true)
                ->where('is_test_data', false)
                ->orderByDesc('version_number')
                ->get(),
        ]);
    }

    public function updateNormalization(UpdateNormalizationConfigRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request): void {
            $nextVersion = ((int) RiskNormalizationConfig::query()->max('version_number')) + 1;

            RiskNormalizationConfig::query()->where('is_active', true)->update(['is_active' => false]);

            RiskNormalizationConfig::create([
                'version_number' => $nextVersion,
                'c1_min' => (float) $validated['c1_min'],
                'c1_max' => (float) $validated['c1_max'],
                'c2_min' => (float) $validated['c2_min'],
                'c2_max' => (float) $validated['c2_max'],
                'c2_is_research_approved' => (bool) ($validated['c2_is_research_approved'] ?? false),
                'c3_min' => (float) $validated['c3_min'],
                'c3_max' => (float) $validated['c3_max'],
                'c3_is_research_approved' => (bool) ($validated['c3_is_research_approved'] ?? false),
                'c4_min' => (float) $validated['c4_min'],
                'c4_max' => (float) $validated['c4_max'],
                'documentation_notes' => trim($validated['documentation_notes']),
                'is_active' => true,
                'created_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Konfigurasi rentang normalisasi baru berhasil disimpan.');
    }

    public function adoptAhpWeights(AdoptAhpWeightsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $ids = array_values(array_unique(array_map('intval', $validated['assessment_ids'])));
        $method = (string) $validated['combination_method'];

        $assessments = AhpAssessment::query()->with('priorityWeights')->whereIn('id', $ids)->get();
        $count = $assessments->count();

        $combined = [];
        foreach (AhpCalculationService::CRITERIA_CODES as $code) {
            if ($method === 'single_evaluator') {
                $weightObj = $assessments->first()->priorityWeights->firstWhere('criterion_code', $code);
                $combined[$code] = (float) ($weightObj?->weight ?? 0.0);
            } elseif ($method === 'geometric_mean') {
                $product = 1.0;
                foreach ($assessments as $assess) {
                    $w = (float) ($assess->priorityWeights->firstWhere('criterion_code', $code)?->weight ?? 0.0);
                    $product *= max($w, 1e-12);
                }
                $combined[$code] = $product ** (1.0 / $count);
            } else {
                $sum = 0.0;
                foreach ($assessments as $assess) {
                    $sum += (float) ($assess->priorityWeights->firstWhere('criterion_code', $code)?->weight ?? 0.0);
                }
                $combined[$code] = $sum / $count;
            }
        }

        $total = array_sum($combined);
        if ($total > 0.0) {
            foreach ($combined as $code => $val) {
                $combined[$code] = $val / $total;
            }
        }

        AhpFinalConfiguration::create([
            'status' => 'adopted',
            'combination_method' => $method,
            'source_assessment_ids' => $ids,
            'adopted_weights' => $combined,
            'methodology_notes' => trim($validated['methodology_notes']),
            'configured_by' => $request->user()->id,
            'configured_at' => now(),
        ]);

        return back()->with('success', 'Bobot AHP aktif berhasil ditetapkan untuk digunakan oleh modul Risk Scoring.');
    }
}
