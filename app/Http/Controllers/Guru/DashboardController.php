<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RiskScoring\RiskScoringController;
use App\Models\Classroom;
use App\Services\DashboardSummaryService;
use App\Services\MasterData\MdmRepository;
use App\Services\ScheduleService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryService $summaryService,
        private readonly ScheduleService $scheduleService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $teacher = $request->user()->resolveTeacher();
        if ($teacher !== null && ! $this->mdmRepository->isLiveMode()) {
            $teacher->load(['educationUnit', 'assignments.classroom', 'assignments.subject']);
        }
        $assignments = $request->user()->resolveTeacherAssignments();

        return Inertia::render('dashboards/guru', [
            'teacher' => $teacher,
            'assignments' => $assignments->values(),
            'summary' => $this->summaryService->forGuru($request->user()),
            'weeklySchedule' => $this->scheduleService->forGuru($teacher),
        ]);
    }

    public function showClassroom(Classroom $classroom): Response
    {
        $this->authorize('view', $classroom);

        if ($this->mdmRepository->isLiveMode()) {
            $students = $this->mdmRepository->students()
                ->where('classroom_id', (int) $classroom->id)
                ->map(function ($s) {
                    $shallow = clone $s;
                    $shallow->unsetRelation('classroom');

                    return $shallow;
                })
                ->values();
            $classroom = clone $classroom;
            $classroom->setRelation('students', $students);
        } else {
            $classroom->load(['educationUnit', 'students.user:id,name,username,email']);
        }

        return Inertia::render('guru/classroom', [
            'classroom' => $classroom,
        ]);
    }

    public function gradeAttendance(Request $request): Response
    {
        $assignments = $request->user()->resolveTeacherAssignments();
        if (! $this->mdmRepository->isLiveMode() && $request->user()->teacher !== null) {
            $assignments = $request->user()->teacher->assignments()
                ->with(['classroom', 'subject'])
                ->get();
        }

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
