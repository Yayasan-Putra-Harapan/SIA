<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RiskScoring\RiskScoringController;
use App\Models\Classroom;
use App\Services\DashboardSummaryService;
use App\Services\ScheduleService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryService $summaryService,
        private readonly ScheduleService $scheduleService
    ) {}

    public function index(Request $request): Response
    {
        $teacher = $request->user()->teacher?->load([
            'educationUnit',
            'assignments.classroom',
            'assignments.subject',
        ]);

        return Inertia::render('dashboards/guru', [
            'teacher' => $teacher,
            'assignments' => $teacher?->assignments ?? [],
            'summary' => $this->summaryService->forGuru($request->user()),
            'weeklySchedule' => $this->scheduleService->forGuru($teacher),
        ]);
    }

    public function showClassroom(Classroom $classroom): Response
    {
        $this->authorize('view', $classroom);

        $classroom->load(['educationUnit', 'students.user:id,name,username,email']);

        return Inertia::render('guru/classroom', [
            'classroom' => $classroom,
        ]);
    }

    public function gradeAttendance(Request $request): Response
    {
        $assignments = $request->user()->teacher?->assignments()
            ->with(['classroom', 'subject'])
            ->get() ?? collect();

        return Inertia::render('shared/module-placeholder', [
            'title' => 'Pengelolaan Nilai & Absensi',
            'description' => 'Area pengelolaan nilai akademik dan absensi sesuai kelas serta mata pelajaran yang ditugaskan kepada Anda.',
            'scopeLabel' => $assignments->count().' penugasan kelas & mata pelajaran aktif',
            'stageNote' => 'Modul input nilai dan absensi siswa akan dikembangkan pada tahap berikutnya.',
            'backRoute' => 'guru.dashboard',
        ]);
    }

    public function riskAnalysis(Request $request): Response
    {
        return app(RiskScoringController::class)->dashboard($request);
    }
}
