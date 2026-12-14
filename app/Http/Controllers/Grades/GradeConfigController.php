<?php

namespace App\Http\Controllers\Grades;

use App\Http\Controllers\Controller;
use App\Http\Requests\Grades\SaveGradeScaleRequest;
use App\Http\Requests\Grades\StoreAssessmentComponentRequest;
use App\Http\Requests\Grades\StoreTeacherAssignmentRequest;
use App\Models\AssessmentComponent;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeScale;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GradeConfigController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('configure', Grade::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $unitId = (int) ($user->education_unit_id ?? 0);
        $isLive = $this->mdmRepository->isLiveMode();

        $scales = GradeScale::query()
            ->with('educationUnit:id,code,name')
            ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $unitId))
            ->orderBy('education_unit_id')
            ->get();

        $components = AssessmentComponent::query()
            ->with(['educationUnit:id,code,name', 'subject:id,code,name'])
            ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $unitId))
            ->orderBy('education_unit_id')
            ->orderBy('id')
            ->get();

        if ($isLive) {
            $assignments = $this->mdmRepository->teacherAssignments()
                ->when(! $isFoundationAdmin, fn ($c) => $c->filter(fn (TeacherAssignment $a): bool => (int) $a->classroom?->education_unit_id === $unitId))
                ->sortByDesc('id')
                ->values();
            $teachers = $this->mdmRepository->teachers()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', $unitId))
                ->sortBy('full_name')
                ->values();
            $classrooms = $this->mdmRepository->classrooms()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', $unitId))
                ->sortBy('name')
                ->values();
            $subjects = $this->mdmRepository->subjects()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', $unitId))
                ->sortBy('name')
                ->values();
        } else {
            $assignments = TeacherAssignment::query()
                ->with([
                    'teacher:id,education_unit_id,full_name,nip',
                    'classroom:id,education_unit_id,name,academic_year',
                    'subject:id,education_unit_id,code,name',
                ])
                ->when(
                    ! $isFoundationAdmin,
                    fn ($q) => $q->whereHas('classroom', fn ($cq) => $cq->where('education_unit_id', $unitId))
                )
                ->orderByDesc('id')
                ->get();
            $teachers = Teacher::query()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $unitId))
                ->orderBy('full_name')
                ->get(['id', 'education_unit_id', 'full_name', 'nip']);
            $classrooms = Classroom::query()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $unitId))
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'name', 'academic_year']);
            $subjects = Subject::query()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $unitId))
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'code', 'name']);
        }

        return Inertia::render('grades/settings', [
            'scales' => $scales,
            'components' => $components,
            'assignments' => $assignments,
            'units' => MasterDataScope::accessibleUnits($user),
            'teachers' => $teachers,
            'classrooms' => $classrooms,
            'subjects' => $subjects,
            'isFoundationAdmin' => $isFoundationAdmin,
            'mdmManaged' => $isLive,
        ]);
    }

    public function saveScale(SaveGradeScaleRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        GradeScale::updateOrCreate(
            ['education_unit_id' => $unitId],
            [
                'min_score' => (float) $validated['min_score'],
                'max_score' => (float) $validated['max_score'],
                'description' => $validated['description'] ?? null,
            ]
        );

        return back()->with('success', 'Skala penilaian unit berhasil disimpan.');
    }

    public function storeComponent(StoreAssessmentComponentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        AssessmentComponent::create([
            'education_unit_id' => $unitId,
            'subject_id' => $validated['subject_id'] ?? null,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'weight' => isset($validated['weight']) ? (float) $validated['weight'] : null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return back()->with('success', 'Komponen penilaian berhasil ditambahkan.');
    }

    public function destroyComponent(Request $request, AssessmentComponent $assessmentComponent): RedirectResponse
    {
        $this->authorize('configure', Grade::class);

        if (
            ! MasterDataScope::isFoundationAdmin($request->user())
            && (int) $request->user()->education_unit_id !== (int) $assessmentComponent->education_unit_id
        ) {
            abort(403, 'Anda tidak memiliki hak akses ke komponen penilaian unit lain.');
        }

        $assessmentComponent->delete();

        return back()->with('success', 'Komponen penilaian berhasil dihapus.');
    }

    public function storeAssignment(StoreTeacherAssignmentRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->post('/guru-mapel', [
                'kelas_id' => (int) $validated['classroom_id'],
                'mata_pelajaran_id' => (int) $validated['subject_id'],
                'guru_id' => (int) $validated['teacher_id'],
                'is_aktif' => true,
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'kelas_id' => 'classroom_id',
                    'mata_pelajaran_id' => 'subject_id',
                    'guru_id' => 'teacher_id',
                ], 'subject_id');
            }

            $this->mdmRepository->clearCache();

            return back()->with('success', 'Penugasan mengajar guru berhasil ditambahkan ke MDM.');
        }

        TeacherAssignment::create([
            'teacher_id' => (int) $validated['teacher_id'],
            'classroom_id' => (int) $validated['classroom_id'],
            'subject_id' => (int) $validated['subject_id'],
            'is_homeroom' => (bool) ($validated['is_homeroom'] ?? false),
        ]);

        return back()->with('success', 'Penugasan mengajar guru berhasil ditambahkan.');
    }

    public function destroyAssignment(Request $request, TeacherAssignment $teacherAssignment): RedirectResponse
    {
        $this->authorize('configure', Grade::class);

        if (! $this->mdmRepository->isLiveMode()) {
            $teacherAssignment->loadMissing('classroom');
        }

        if (
            ! MasterDataScope::isFoundationAdmin($request->user())
            && (int) $request->user()->education_unit_id !== (int) $teacherAssignment->classroom?->education_unit_id
        ) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus penugasan unit lain.');
        }

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->delete('/guru-mapel/' . $teacherAssignment->id);
            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menghapus penugasan guru di MDM.');
            }
            $this->mdmRepository->clearCache();

            return back()->with('success', 'Penugasan mengajar guru berhasil dihapus dari MDM.');
        }

        $teacherAssignment->delete();

        return back()->with('success', 'Penugasan mengajar guru berhasil dihapus.');
    }
}
