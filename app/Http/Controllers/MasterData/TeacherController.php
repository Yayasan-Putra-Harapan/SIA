<?php

namespace App\Http\Controllers\MasterData;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreTeacherRequest;
use App\Http\Requests\MasterData\UpdateTeacherRequest;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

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

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->post('/guru', [
                'nip' => $validated['nip'] ?? null,
                'nuptk' => $validated['nuptk'] ?? null,
                'nik' => $validated['nip'] ?? $validated['nuptk'] ?? ('3302' . now()->format('ymdHis')),
                'nama' => trim((string) $validated['full_name']),
                'jenis_kelamin' => $validated['gender'] ?? 'L',
                'tempat_lahir' => $validated['birth_place'] ?? null,
                'tanggal_lahir' => $validated['birth_date'] ?? '1990-01-01',
                'unit_id' => $unitId,
                'role' => 'guru',
                'roles' => ['guru'],
                'status_kepegawaian' => 'tetap',
                'telepon' => $validated['phone'] ?? '',
                'email' => $validated['email'] ?? '',
                'alamat' => $validated['address'] ?? null,
                'tanggal_masuk' => now()->toDateString(),
                'is_aktif' => (bool) ($validated['is_active'] ?? true),
                'password' => Str::password(16),
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'nama' => 'full_name',
                    'jenis_kelamin' => 'gender',
                    'tempat_lahir' => 'birth_place',
                    'tanggal_lahir' => 'birth_date',
                    'unit_id' => 'education_unit_id',
                    'telepon' => 'phone',
                    'alamat' => 'address',
                ], 'email');
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.teachers.index')
                ->with('success', 'Data guru berhasil ditambahkan ke MDM.');
        }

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

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->put('/guru/' . $teacher->id, [
                'nip' => $validated['nip'] ?? null,
                'nuptk' => $validated['nuptk'] ?? null,
                'nik' => $teacher->getAttribute('mdm_nik') ?: ($validated['nip'] ?? $validated['nuptk'] ?? ('3302' . str_pad((string) $teacher->id, 12, '0', STR_PAD_LEFT))),
                'nama' => trim((string) $validated['full_name']),
                'jenis_kelamin' => $validated['gender'] ?? $teacher->gender ?? 'L',
                'tempat_lahir' => $validated['birth_place'] ?? null,
                'tanggal_lahir' => $validated['birth_date'] ?? $teacher->birth_date?->format('Y-m-d') ?? '1990-01-01',
                'unit_id' => $unitId,
                'role' => $teacher->getAttribute('mdm_role') ?? 'guru',
                'roles' => $teacher->getAttribute('mdm_roles') ?? ['guru'],
                'status_kepegawaian' => $teacher->getAttribute('mdm_status_kepegawaian') ?? 'tetap',
                'telepon' => $validated['phone'] ?? $teacher->phone ?? '',
                'email' => $validated['email'] ?? $teacher->email ?? '',
                'alamat' => $validated['address'] ?? null,
                'pendidikan_terakhir' => $teacher->getAttribute('mdm_pendidikan_terakhir'),
                'tanggal_masuk' => $teacher->getAttribute('mdm_tanggal_masuk') ?? now()->toDateString(),
                'is_aktif' => (bool) ($validated['is_active'] ?? $teacher->is_active),
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'nama' => 'full_name',
                    'jenis_kelamin' => 'gender',
                    'tempat_lahir' => 'birth_place',
                    'tanggal_lahir' => 'birth_date',
                    'unit_id' => 'education_unit_id',
                    'telepon' => 'phone',
                    'alamat' => 'address',
                ], 'email');
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.teachers.index')
                ->with('success', 'Data guru berhasil diperbarui di MDM.');
        }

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

        $nextActive = ! $teacher->is_active;

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->put('/guru/' . $teacher->id, [
                'nip' => $teacher->nip,
                'nuptk' => $teacher->nuptk,
                'nik' => $teacher->getAttribute('mdm_nik') ?: ('3302' . str_pad((string) $teacher->id, 12, '0', STR_PAD_LEFT)),
                'nama' => $teacher->full_name,
                'jenis_kelamin' => $teacher->gender ?? 'L',
                'tempat_lahir' => $teacher->birth_place,
                'tanggal_lahir' => $teacher->birth_date?->format('Y-m-d') ?? '1990-01-01',
                'unit_id' => (int) $teacher->education_unit_id,
                'role' => $teacher->getAttribute('mdm_role') ?? 'guru',
                'roles' => $teacher->getAttribute('mdm_roles') ?? ['guru'],
                'status_kepegawaian' => $teacher->getAttribute('mdm_status_kepegawaian') ?? 'tetap',
                'telepon' => $teacher->phone ?? '',
                'email' => $teacher->email ?? '',
                'alamat' => $teacher->address,
                'pendidikan_terakhir' => $teacher->getAttribute('mdm_pendidikan_terakhir'),
                'tanggal_masuk' => $teacher->getAttribute('mdm_tanggal_masuk') ?? now()->toDateString(),
                'is_aktif' => $nextActive,
            ]);

            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal mengubah status guru di MDM.');
            }

            $this->mdmRepository->clearCache();
            $statusLabel = $nextActive ? 'diaktifkan' : 'dinonaktifkan';

            return back()->with('success', "Status guru {$teacher->full_name} berhasil {$statusLabel}.");
        }

        $teacher->update([
            'is_active' => $nextActive,
        ]);

        $statusLabel = $teacher->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Status guru {$teacher->full_name} berhasil {$statusLabel}.");
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        $this->authorize('delete', $teacher);

        if ($this->mdmRepository->isLiveMode()) {
            $hasAssignments = $this->mdmRepository->teacherAssignments()->where('teacher_id', (int) $teacher->id)->isNotEmpty();
            $hasHomeroom = $this->mdmRepository->classrooms()->where('homeroom_teacher_id', (int) $teacher->id)->isNotEmpty();

            if ($hasAssignments || $hasHomeroom) {
                return back()->with('error', 'Data guru tidak dapat dihapus karena masih menjadi wali kelas atau memiliki penugasan mengajar.');
            }

            $res = $this->apiService->delete('/guru/' . $teacher->id);
            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menghapus data guru di MDM.');
            }

            $this->mdmRepository->clearCache();

            return back()->with('success', 'Data guru berhasil dihapus dari MDM.');
        }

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
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $linkedUserIds = $this->mdmRepository->teachers()
                ->pluck('user_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $availableUsers = $this->mdmRepository->users()
                ->filter(function (User $u) use ($linkedUserIds, $editingTeacher, $isFoundationAdmin, $user): bool {
                    if (! $u->hasRole(UserRole::GURU)) {
                        return false;
                    }
                    if (! $isFoundationAdmin && (int) $u->education_unit_id !== (int) ($user->education_unit_id ?? 0)) {
                        return false;
                    }
                    if ($editingTeacher?->user_id !== null && (int) $u->id === (int) $editingTeacher->user_id) {
                        return true;
                    }

                    return ! in_array((int) $u->id, $linkedUserIds, true);
                })
                ->sortBy('name')
                ->map(fn (User $u): array => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'username' => $u->username,
                    'email' => $u->email,
                    'education_unit_id' => $u->education_unit_id,
                ])
                ->values();
        } else {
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
        }

        return [
            'teacher' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'availableUsers' => $availableUsers,
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
        ];
    }
}
