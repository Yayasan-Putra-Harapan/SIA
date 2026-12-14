<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RiskScoring\RiskScoringController;
use App\Models\EducationUnit;
use App\Services\DashboardSummaryService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryService $summaryService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $unit = $this->resolveAuthorizedUnit($request);

        return Inertia::render('dashboards/admin-sekolah', [
            'unit' => $this->hydrateUnitCounts($unit),
            ...$this->summaryService->forAdminSekolah($unit, $request),
        ]);
    }

    public function showUnit(EducationUnit $educationUnit): Response
    {
        $this->authorize('view', $educationUnit);

        return Inertia::render('dashboards/admin-sekolah', [
            'unit' => $this->hydrateUnitCounts($educationUnit),
        ]);
    }

    public function academic(Request $request): Response
    {
        $unit = $this->resolveAuthorizedUnit($request);

        return Inertia::render('admin-sekolah/academic', [
            'unit' => $this->hydrateUnitCounts($unit),
        ]);
    }

    private function hydrateUnitCounts(EducationUnit $unit): EducationUnit
    {
        if (! $this->mdmRepository->isLiveMode()) {
            return $unit->loadCount(['teachers', 'students', 'classrooms', 'subjects']);
        }

        $unit->setAttribute('teachers_count', $this->mdmRepository->teachers()->where('education_unit_id', (int) $unit->id)->count());
        $unit->setAttribute('students_count', $this->mdmRepository->students()->where('education_unit_id', (int) $unit->id)->count());
        $unit->setAttribute('classrooms_count', $this->mdmRepository->classrooms()->where('education_unit_id', (int) $unit->id)->count());
        $unit->setAttribute('subjects_count', $this->mdmRepository->subjects()->where('education_unit_id', (int) $unit->id)->count());

        return $unit;
    }

    public function riskAnalysis(Request $request): Response
    {
        $unit = $this->resolveAuthorizedUnit($request);

        if (! $unit->has_risk_analysis) {
            abort(403, 'Analisis risiko prestasi akademik hanya tersedia untuk unit SD, SMP, atau SMA.');
        }

        return app(RiskScoringController::class)->dashboard($request);
    }

    private function resolveAuthorizedUnit(Request $request): EducationUnit
    {
        $unit = $request->user()->educationUnit;

        if ($unit === null) {
            abort(403, 'Akun Admin Sekolah belum terhubung dengan unit pendidikan.');
        }

        $this->authorize('view', $unit);

        return $unit;
    }
}
