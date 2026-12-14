<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreEducationUnitRequest;
use App\Http\Requests\MasterData\UpdateEducationUnitRequest;
use App\Models\Alumnus;
use App\Models\EducationUnit;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class EducationUnitController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', EducationUnit::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $search = trim((string) $request->string('search'));
        $level = (string) $request->string('level');
        $status = (string) $request->string('status');

        if ($this->mdmRepository->isLiveMode()) {
            $teachersByUnit = $this->mdmRepository->teachers()->groupBy('education_unit_id');
            $classesByUnit = $this->mdmRepository->classrooms()->groupBy('education_unit_id');
            $subjectsByUnit = $this->mdmRepository->subjects()->groupBy('education_unit_id');
            $studentsByUnit = $this->mdmRepository->students()->groupBy('education_unit_id');

            $items = $this->mdmRepository->units()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('id', (int) ($user->education_unit_id ?? 0)))
                ->when($search !== '', function ($c) use ($search) {
                    $needle = mb_strtolower($search);

                    return $c->filter(fn (EducationUnit $u): bool => str_contains(mb_strtolower((string) $u->name), $needle)
                        || str_contains(mb_strtolower((string) $u->code), $needle)
                        || str_contains(mb_strtolower((string) $u->address), $needle));
                })
                ->when($level !== '' && $level !== 'all', fn ($c) => $c->where('level', $level))
                ->when($status === 'active', fn ($c) => $c->where('is_active', true))
                ->when($status === 'inactive', fn ($c) => $c->where('is_active', false))
                ->sortBy('id')
                ->values()
                ->map(function (EducationUnit $u) use ($teachersByUnit, $classesByUnit, $subjectsByUnit, $studentsByUnit): EducationUnit {
                    $u->setAttribute('teachers_count', $teachersByUnit->get($u->id, collect())->count());
                    $u->setAttribute('classrooms_count', $classesByUnit->get($u->id, collect())->count());
                    $u->setAttribute('subjects_count', $subjectsByUnit->get($u->id, collect())->count());
                    $u->setAttribute('students_count', $studentsByUnit->get($u->id, collect())->count());

                    return $u;
                });

            $page = max(1, $request->integer('page', 1));
            $units = new LengthAwarePaginator(
                $items->forPage($page, 10)->values(),
                $items->count(),
                10,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $query = EducationUnit::query()
                ->withCount(['teachers', 'classrooms', 'subjects', 'students'])
                ->orderBy('id');

            if (! $isFoundationAdmin) {
                $query->whereKey($user->education_unit_id ?? 0);
            }

            if ($search !== '') {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            }

            if ($level !== '' && $level !== 'all') {
                $query->where('level', $level);
            }

            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }

            $units = $query->paginate(10)->withQueryString();
        }

        return Inertia::render('master-data/education-units/index', [
            'units' => $units,
            'filters' => [
                'search' => $search,
                'level' => $level,
                'status' => $status,
            ],
            'canCreate' => $isFoundationAdmin,
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', EducationUnit::class);

        return Inertia::render('master-data/education-units/form', [
            'unit' => null,
            'isFoundationAdmin' => true,
        ]);
    }

    public function store(StoreEducationUnitRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->post('/units', [
                'kode_unit' => $validated['code'],
                'nama_unit' => $validated['name'],
                'jenjang' => $this->toMdmLevel((string) $validated['level']),
                'alamat' => $validated['address'] ?? null,
                'telepon' => $validated['phone'] ?? null,
                'email' => null,
                'kepala_sekolah' => null,
                'is_aktif' => (bool) ($validated['is_active'] ?? true),
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'kode_unit' => 'code',
                    'nama_unit' => 'name',
                    'jenjang' => 'level',
                    'alamat' => 'address',
                    'telepon' => 'phone',
                ], 'code');
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.education-units.index')
                ->with('success', 'Unit pendidikan berhasil ditambahkan ke MDM.');
        }

        EducationUnit::create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'level' => $validated['level'],
            'has_risk_analysis' => EducationUnit::levelSupportsRiskAnalysis($validated['level']),
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()
            ->route('master-data.education-units.index')
            ->with('success', 'Unit pendidikan berhasil ditambahkan.');
    }

    public function show(EducationUnit $educationUnit): Response
    {
        $this->authorize('view', $educationUnit);

        if ($this->mdmRepository->isLiveMode()) {
            $uid = (int) $educationUnit->id;
            $educationUnit->setAttribute('teachers_count', $this->mdmRepository->teachers()->where('education_unit_id', $uid)->count());
            $educationUnit->setAttribute('classrooms_count', $this->mdmRepository->classrooms()->where('education_unit_id', $uid)->count());
            $educationUnit->setAttribute('subjects_count', $this->mdmRepository->subjects()->where('education_unit_id', $uid)->count());
            $educationUnit->setAttribute('students_count', $this->mdmRepository->students()->where('education_unit_id', $uid)->count());
            $educationUnit->setAttribute('alumni_count', Alumnus::query()->where('education_unit_id', $uid)->count());
        } else {
            $educationUnit->loadCount(['teachers', 'classrooms', 'subjects', 'students', 'alumni']);
        }

        return Inertia::render('master-data/education-units/show', [
            'unit' => $educationUnit,
            'canEdit' => auth()->user()?->can('update', $educationUnit) ?? false,
        ]);
    }

    public function edit(Request $request, EducationUnit $educationUnit): Response
    {
        $this->authorize('update', $educationUnit);

        return Inertia::render('master-data/education-units/form', [
            'unit' => $educationUnit,
            'isFoundationAdmin' => MasterDataScope::isFoundationAdmin($request->user()),
        ]);
    }

    public function update(UpdateEducationUnitRequest $request, EducationUnit $educationUnit): RedirectResponse
    {
        $validated = $request->validated();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($request->user());

        if ($this->mdmRepository->isLiveMode()) {
            $payload = $isFoundationAdmin
                ? [
                    'kode_unit' => $validated['code'],
                    'nama_unit' => $validated['name'],
                    'jenjang' => $this->toMdmLevel((string) $validated['level'], $educationUnit->getAttribute('mdm_raw_level')),
                    'alamat' => $validated['address'] ?? null,
                    'telepon' => $validated['phone'] ?? null,
                    'email' => $educationUnit->getAttribute('mdm_email'),
                    'kepala_sekolah' => $educationUnit->getAttribute('principal_name'),
                    'is_aktif' => (bool) ($validated['is_active'] ?? $educationUnit->is_active),
                ]
                : [
                    'kode_unit' => $educationUnit->code,
                    'nama_unit' => $educationUnit->name,
                    'jenjang' => $this->toMdmLevel((string) $educationUnit->level, $educationUnit->getAttribute('mdm_raw_level')),
                    'alamat' => $validated['address'] ?? null,
                    'telepon' => $validated['phone'] ?? null,
                    'email' => $educationUnit->getAttribute('mdm_email'),
                    'kepala_sekolah' => $educationUnit->getAttribute('principal_name'),
                    'is_aktif' => (bool) $educationUnit->is_active,
                ];

            $res = $this->apiService->put('/units/' . $educationUnit->id, $payload);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'kode_unit' => 'code',
                    'nama_unit' => 'name',
                    'jenjang' => 'level',
                    'alamat' => 'address',
                    'telepon' => 'phone',
                ], 'code');
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.education-units.index')
                ->with('success', 'Informasi unit pendidikan berhasil diperbarui di MDM.');
        }

        if ($isFoundationAdmin) {
            $educationUnit->update([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'level' => $validated['level'],
                'has_risk_analysis' => EducationUnit::levelSupportsRiskAnalysis($validated['level']),
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'is_active' => $validated['is_active'] ?? $educationUnit->is_active,
            ]);
        } else {
            $educationUnit->update([
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
            ]);
        }

        return redirect()
            ->route('master-data.education-units.index')
            ->with('success', 'Informasi unit pendidikan berhasil diperbarui.');
    }

    public function toggleActive(EducationUnit $educationUnit): RedirectResponse
    {
        $this->authorize('toggleActive', $educationUnit);

        $nextActive = ! $educationUnit->is_active;

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->put('/units/' . $educationUnit->id, [
                'kode_unit' => $educationUnit->code,
                'nama_unit' => $educationUnit->name,
                'jenjang' => $this->toMdmLevel((string) $educationUnit->level, $educationUnit->getAttribute('mdm_raw_level')),
                'alamat' => $educationUnit->address,
                'telepon' => $educationUnit->phone,
                'email' => $educationUnit->getAttribute('mdm_email'),
                'kepala_sekolah' => $educationUnit->getAttribute('principal_name'),
                'is_aktif' => $nextActive,
            ]);

            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal mengubah status unit pada MDM.');
            }

            $this->mdmRepository->clearCache();
            $statusLabel = $nextActive ? 'diaktifkan' : 'dinonaktifkan';

            return back()->with('success', "Unit pendidikan {$educationUnit->name} berhasil {$statusLabel}.");
        }

        $educationUnit->update([
            'is_active' => $nextActive,
        ]);

        $statusLabel = $educationUnit->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Unit pendidikan {$educationUnit->name} berhasil {$statusLabel}.");
    }

    private function toMdmLevel(string $localLevel, ?string $rawMdmLevel = null): string
    {
        if ($rawMdmLevel !== null && $rawMdmLevel !== '' && $localLevel === match (strtoupper($rawMdmLevel)) {
            'PG', 'KB' => 'kb',
            default => strtolower($rawMdmLevel),
        }) {
            return strtoupper($rawMdmLevel);
        }

        return match (strtolower($localLevel)) {
            'kb', 'pg' => 'PG',
            'tpa' => 'TPA',
            'tk' => 'TK',
            'sd' => 'SD',
            'smp' => 'SMP',
            'sma' => 'SMA',
            'boarding' => 'BOARDING',
            default => strtoupper($localLevel),
        };
    }
}
