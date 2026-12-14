<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreClassroomRequest;
use App\Http\Requests\MasterData\UpdateClassroomRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Teacher;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class ClassroomController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Classroom::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitId = (string) $request->string('education_unit_id');
        $academicYearId = (string) $request->string('academic_year_id');
        $status = (string) $request->string('status');

        if ($this->mdmRepository->isLiveMode()) {
            $studentsByClass = $this->mdmRepository->students()->groupBy('classroom_id');
            $assignmentsByClass = $this->mdmRepository->teacherAssignments()->groupBy('classroom_id');

            $items = $this->mdmRepository->classrooms()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitId !== '' && $unitId !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitId))
                ->when($academicYearId !== '' && $academicYearId !== 'all', fn ($c) => $c->where('academic_year_id', (int) $academicYearId))
                ->when($search !== '', function ($c) use ($search) {
                    $needle = mb_strtolower($search);

                    return $c->filter(fn (Classroom $cls): bool => str_contains(mb_strtolower((string) $cls->name), $needle)
                        || str_contains(mb_strtolower((string) $cls->grade_level), $needle));
                })
                ->when($status === 'active', fn ($c) => $c->where('is_active', true))
                ->when($status === 'inactive', fn ($c) => $c->where('is_active', false))
                ->map(function (Classroom $c) use ($studentsByClass, $assignmentsByClass): Classroom {
                    $c->setAttribute('students_count', $studentsByClass->get($c->id, collect())->count());
                    $c->setAttribute('teacher_assignments_count', $assignmentsByClass->get($c->id, collect())->count());

                    return $c;
                })
                ->sortBy(fn (Classroom $c): string => sprintf('%04d-%s-%s', (int) $c->education_unit_id, (string) (9999 - (int) substr((string) $c->academic_year, 0, 4)), (string) $c->name))
                ->values();

            $page = max(1, $request->integer('page', 1));
            $classrooms = new LengthAwarePaginator(
                $items->forPage($page, 10)->values(),
                $items->count(),
                10,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $query = Classroom::query()
                ->with([
                    'educationUnit:id,code,name',
                    'academicYearRelation:id,name,is_active',
                    'homeroomTeacher:id,full_name,nip',
                ])
                ->withCount(['students', 'teacherAssignments'])
                ->orderBy('education_unit_id')
                ->orderByDesc('academic_year')
                ->orderBy('name');

            if (! $isFoundationAdmin) {
                $query->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }

            if ($academicYearId !== '' && $academicYearId !== 'all') {
                $query->where('academic_year_id', (int) $academicYearId);
            }

            if ($search !== '') {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('grade_level', 'like', "%{$search}%");
                });
            }

            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }

            $classrooms = $query->paginate(10)->withQueryString();
        }

        return Inertia::render('master-data/classrooms/index', [
            'classrooms' => $classrooms,
            'units' => MasterDataScope::accessibleUnits($user),
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'filters' => [
                'search' => $search,
                'education_unit_id' => $unitId,
                'academic_year_id' => $academicYearId,
                'status' => $status,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Classroom::class);

        return Inertia::render('master-data/classrooms/form', $this->formProps($request));
    }

    public function store(StoreClassroomRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );
        $academicYear = AcademicYear::query()->findOrFail((int) $validated['academic_year_id']);

        Classroom::create([
            'education_unit_id' => $unitId,
            'academic_year_id' => $academicYear->id,
            'academic_year' => $academicYear->name,
            'name' => trim($validated['name']),
            'grade_level' => $validated['grade_level'] ?? null,
            'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()
            ->route('master-data.classrooms.index')
            ->with('success', 'Data kelas berhasil ditambahkan.');
    }

    public function show(Classroom $classroom): Response
    {
        $this->authorize('view', $classroom);

        if ($this->mdmRepository->isLiveMode()) {
            $classroom->setAttribute(
                'students_count',
                $this->mdmRepository->students()->where('classroom_id', (int) $classroom->id)->count()
            );
        } else {
            $classroom->load([
                'educationUnit:id,code,name',
                'academicYearRelation:id,name,is_active',
                'homeroomTeacher:id,full_name,nip,phone',
                'teacherAssignments.teacher:id,full_name,nip',
                'teacherAssignments.subject:id,code,name',
            ])->loadCount('students');
        }

        return Inertia::render('master-data/classrooms/show', [
            'classroom' => $classroom,
        ]);
    }

    public function edit(Request $request, Classroom $classroom): Response
    {
        $this->authorize('update', $classroom);

        return Inertia::render('master-data/classrooms/form', array_merge(
            $this->formProps($request),
            ['classroom' => $classroom]
        ));
    }

    public function update(UpdateClassroomRequest $request, Classroom $classroom): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : $classroom->education_unit_id
        );
        $academicYear = AcademicYear::query()->findOrFail((int) $validated['academic_year_id']);

        $classroom->update([
            'education_unit_id' => $unitId,
            'academic_year_id' => $academicYear->id,
            'academic_year' => $academicYear->name,
            'name' => trim($validated['name']),
            'grade_level' => $validated['grade_level'] ?? null,
            'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
            'is_active' => $validated['is_active'] ?? $classroom->is_active,
        ]);

        return redirect()
            ->route('master-data.classrooms.index')
            ->with('success', 'Data kelas berhasil diperbarui.');
    }

    public function toggleActive(Classroom $classroom): RedirectResponse
    {
        $this->authorize('update', $classroom);

        $classroom->update([
            'is_active' => ! $classroom->is_active,
        ]);

        $statusLabel = $classroom->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Kelas {$classroom->name} berhasil {$statusLabel}.");
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $this->authorize('delete', $classroom);

        if ($classroom->hasDependencies()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa atau penugasan guru.');
        }

        $classroom->delete();

        return back()->with('success', 'Data kelas berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request): array
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $teachersQuery = Teacher::query()
            ->where('is_active', true)
            ->orderBy('full_name')
            ->select(['id', 'education_unit_id', 'full_name', 'nip']);

        if (! $isFoundationAdmin) {
            $teachersQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        }

        return [
            'classroom' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'teachers' => $teachersQuery->get(),
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
        ];
    }
}
