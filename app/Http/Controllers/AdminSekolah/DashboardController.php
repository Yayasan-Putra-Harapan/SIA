<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RiskScoring\RiskScoringController;
use App\Models\EducationUnit;
use App\Services\DashboardSummaryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardSummaryService $summaryService) {}

    public function index(Request $request): Response
    {
        $unit = $this->resolveAuthorizedUnit($request);

        return Inertia::render('dashboards/admin-sekolah', [
            'unit' => $unit->loadCount(['teachers', 'students', 'classrooms']),
            ...$this->summaryService->forAdminSekolah($unit, $request),
        ]);
    }

    public function showUnit(EducationUnit $educationUnit): Response
    {
        $this->authorize('view', $educationUnit);

        return Inertia::render('dashboards/admin-sekolah', [
            'unit' => $educationUnit->loadCount(['teachers', 'students', 'classrooms']),
        ]);
    }

    public function academic(Request $request): Response
    {
        $unit = $this->resolveAuthorizedUnit($request);

        return Inertia::render('admin-sekolah/academic', [
            'unit' => $unit->loadCount(['teachers', 'classrooms', 'subjects', 'students']),
        ]);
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
