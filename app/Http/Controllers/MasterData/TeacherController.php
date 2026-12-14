<?php

namespace App\Http\Controllers\MasterData;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreTeacherRequest;
use App\Http\Requests\MasterData\UpdateTeacherRequest;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Teacher::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitId = (string) $request->string('education_unit_id');
        $status = (string) $request->string('status');

        if ($this->mdmRepository->isLiveMode()) {
            $assignmentsByTeacher = $this->mdmRepository->teacherAssignments()->groupBy('teacher_id');
            $homeroomsByTeacher = $this->mdmRepository->classrooms()
                ->whereNotNull('homeroom_teacher_id')
                ->groupBy('homeroom_teacher_id');

            $items = $this->mdmRepository->teachers()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitId !== '' && $unitId !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitId))
                ->when($search !== '', function ($c) use ($search) {
                    $needle = mb_strtolower($search);

                    return $c->filter(fn (Teacher $t): bool => str_contains(mb_strtolower((string) $t->full_name), $needle)
                        || str_contains(mb_strtolower((string) $t->nip), $needle)
                        || str_contains(mb_strtolower((string) $t->nuptk), $needle)
                        || str_contains(mb_strtolower((string) $t->email), $needle));
                })
                ->when($status === 'active', fn ($c) => $c->where('is_active', true))
                ->when($status === 'inactive', fn ($c) => $c->where('is_active', false))
                ->map(function (Teacher $t) use ($assignmentsByTeacher, $homeroomsByTeacher): Teacher {
                    $t->setAttribute('assignments_count', $assignmentsByTeacher->get($t->id, collect())->count());
                    $t->setAttribute('homeroom_classrooms_count', $homeroomsByTeacher->get($t->id, collect())->count());

                    return $t;
                })
                ->sortBy('full_name')
                ->values();

            $page = max(1, $request->integer('page', 1));
            $teachers = new LengthAwarePaginator(
                $items->forPage($page, 10)->values(),
                $items->count(),
                10,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $query = Teacher::query()
                ->with([
                    'educationUnit:id,code,name',
                    'user:id,name,username,email',
                ])
                ->withCount(['assignments', 'homeroomClassrooms'])
                ->orderBy('full_name');

            if (! $isFoundationAdmin) {
                $query->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }

            if ($search !== '') {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nip', 'like', "%{$search}%")
                        ->orWhere('nuptk', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            }

            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }

            $teachers = $query->paginate(10)->withQueryString();
        }

        return Inertia::render('master-data/teachers/index', [
            'teachers' => $teachers,
            'units' => MasterDataScope::accessibleUnits($user),
            'filters' => [
                'search' => $search,
                'education_unit_id' => $unitId,
                'status' => $status,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Teacher::class);

        return Inertia::render('master-data/teachers/form', $this->formProps($request));
    }

    public function store(StoreTeacherRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        Teacher::create([
            'education_unit_id' => $unitId,
            'user_id' => $validated['user_id'] ?? null,
            'full_name' => trim($validated['full_name']),
            'nip' => $validated['nip'] ?? null,
            'nuptk' => $validated['nuptk'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'birth_place' => $validated['birth_place'] ?? null,
            'birth_date' => $validated['birth_date'] ?? null,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()
            ->route('master-data.teachers.index')
            ->with('success', 'Data guru berhasil ditambahkan.');
    }

    public function show(Teacher $teacher): Response
    {
        $this->authorize('view', $teacher);

        if (! $this->mdmRepository->isLiveMode()) {
            $teacher->load([
                'educationUnit:id,code,name',
                'user:id,name,username,email',
                'assignments.classroom:id,name,academic_year',
                'assignments.subject:id,code,name',
                'homeroomClassrooms:id,name,academic_year',
            ]);
        }

        return Inertia::render('master-data/teachers/show', [
            'teacher' => $teacher,
        ]);
    }

    public function edit(Request $request, Teacher $teacher): Response
    {
        $this->authorize('update', $teacher);

        return Inertia::render('master-data/teachers/form', array_merge(
            $this->formProps($request, $teacher),
            ['teacher' => $teacher]
        ));
    }

    public function update(UpdateTeacherRequest $request, Teacher $teacher): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : $teacher->education_unit_id
        );

        $teacher->update([
            'education_unit_id' => $unitId,
            'user_id' => $validated['user_id'] ?? null,
            'full_name' => trim($validated['full_name']),
            'nip' => $validated['nip'] ?? null,
            'nuptk' => $validated['nuptk'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'birth_place' => $validated['birth_place'] ?? null,
            'birth_date' => $validated['birth_date'] ?? null,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_active' => $validated['is_active'] ?? $teacher->is_active,
        ]);

        return redirect()
            ->route('master-data.teachers.index')
            ->with('success', 'Data guru berhasil diperbarui.');
    }

    public function toggleActive(Teacher $teacher): RedirectResponse
    {
        $this->authorize('update', $teacher);

        $teacher->update([
            'is_active' => ! $teacher->is_active,
        ]);

        $statusLabel = $teacher->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Status guru {$teacher->full_name} berhasil {$statusLabel}.");
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        $this->authorize('delete', $teacher);

        if ($teacher->hasDependencies()) {
            return back()->with('error', 'Data guru tidak dapat dihapus karena masih menjadi wali kelas atau memiliki penugasan mengajar.');
        }

        $teacher->delete();

        return back()->with('success', 'Data guru berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request, ?Teacher $editingTeacher = null): array
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        // Hanya tampilkan akun login Guru yang belum ditautkan ke guru lain (atau yang sedang ditautkan ke guru ini)
        $availableUsers = User::query()
            ->whereHas('role', fn ($query) => $query->where('name', UserRole::GURU->value))
            ->where(function ($query) use ($editingTeacher): void {
                $query->whereDoesntHave('teacher');
                if ($editingTeacher?->user_id !== null) {
                    $query->orWhere('id', $editingTeacher->user_id);
                }
            })
            ->when(! $isFoundationAdmin, fn ($query) => $query->where('education_unit_id', $user->education_unit_id ?? 0))
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'email', 'education_unit_id']);

        return [
            'teacher' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'availableUsers' => $availableUsers,
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
        ];
    }
}
