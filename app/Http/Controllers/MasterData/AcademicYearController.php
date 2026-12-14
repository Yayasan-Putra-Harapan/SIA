<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreAcademicYearRequest;
use App\Http\Requests\MasterData\StoreSemesterRequest;
use App\Http\Requests\MasterData\UpdateAcademicYearRequest;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\SubjectKkm;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AcademicYear::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitFilter = (string) $request->string('education_unit_id');
        $status = (string) $request->string('status');

        if ($this->mdmRepository->isLiveMode()) {
            $classesByYear = $this->mdmRepository->classrooms()->groupBy('academic_year_id');
            $kkmsByYear = SubjectKkm::query()
                ->selectRaw('academic_year_id, COUNT(*) as agg_count')
                ->groupBy('academic_year_id')
                ->pluck('agg_count', 'academic_year_id');

            $items = $this->mdmRepository->academicYears()
                ->when(! $isFoundationAdmin, function ($c) use ($user) {
                    $unitId = (int) ($user->education_unit_id ?? 0);

                    return $c->filter(fn (AcademicYear $y): bool => $y->education_unit_id === null || (int) $y->education_unit_id === $unitId);
                })
                ->when($search !== '', fn ($c) => $c->filter(fn (AcademicYear $y): bool => str_contains(mb_strtolower((string) $y->name), mb_strtolower($search))))
                ->when($unitFilter === 'global', fn ($c) => $c->whereNull('education_unit_id'))
                ->when($unitFilter !== '' && $unitFilter !== 'all' && $unitFilter !== 'global', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->when($status === 'active', fn ($c) => $c->where('is_active', true))
                ->when($status === 'inactive', fn ($c) => $c->where('is_active', false))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values()
                ->map(function (AcademicYear $y) use ($classesByYear, $kkmsByYear): AcademicYear {
                    $y->setAttribute('classrooms_count', $classesByYear->get($y->id, collect())->count());
                    $y->setAttribute('subject_kkms_count', (int) ($kkmsByYear[$y->id] ?? 0));

                    return $y;
                });

            $page = max(1, $request->integer('page', 1));
            $academicYears = new LengthAwarePaginator(
                $items->forPage($page, 10)->values(),
                $items->count(),
                10,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $query = AcademicYear::query()
                ->with([
                    'educationUnit:id,code,name',
                    'semesters' => fn ($semesterQuery) => $semesterQuery->orderBy('type'),
                ])
                ->withCount(['classrooms', 'subjectKkms'])
                ->orderByDesc('is_active')
                ->orderByDesc('name');

            if (! $isFoundationAdmin) {
                $unitId = $user->education_unit_id ?? 0;
                $query->where(function ($subQuery) use ($unitId): void {
                    $subQuery->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $unitId);
                });
            }

            if ($search !== '') {
                $query->where('name', 'like', "%{$search}%");
            }

            if ($unitFilter === 'global') {
                $query->whereNull('education_unit_id');
            } elseif ($unitFilter !== '' && $unitFilter !== 'all') {
                $query->where('education_unit_id', (int) $unitFilter);
            }

            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }

            $academicYears = $query->paginate(10)->withQueryString();
        }

        return Inertia::render('master-data/academic-years/index', [
            'academicYears' => $academicYears,
            'units' => MasterDataScope::accessibleUnits($user),
            'filters' => [
                'search' => $search,
                'education_unit_id' => $unitFilter,
                'status' => $status,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function store(StoreAcademicYearRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $requestedUnitId = isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null;
        $scopedUnitId = MasterDataScope::resolveNullableUnitIdForAcademicYear($request->user(), $requestedUnitId);
        $shouldActivate = (bool) ($validated['is_active'] ?? false);

        DB::transaction(function () use ($validated, $scopedUnitId, $shouldActivate): void {
            if ($shouldActivate) {
                $this->deactivateOtherYearsInScope($scopedUnitId);
            }

            $academicYear = AcademicYear::create([
                'education_unit_id' => $scopedUnitId,
                'name' => $validated['name'],
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'is_active' => $shouldActivate,
            ]);

            if ($validated['create_default_semesters'] ?? true) {
                Semester::create([
                    'academic_year_id' => $academicYear->id,
                    'type' => 'ganjil',
                    'name' => 'Semester Ganjil',
                    'is_active' => false,
                ]);
                Semester::create([
                    'academic_year_id' => $academicYear->id,
                    'type' => 'genap',
                    'name' => 'Semester Genap',
                    'is_active' => false,
                ]);
            }
        });

        return back()->with('success', 'Tahun ajaran berhasil ditambahkan.');
    }

    public function update(UpdateAcademicYearRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $validated = $request->validated();
        $requestedUnitId = isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null;
        $scopedUnitId = MasterDataScope::resolveNullableUnitIdForAcademicYear($request->user(), $requestedUnitId);

        $academicYear->update([
            'education_unit_id' => $scopedUnitId,
            'name' => $validated['name'],
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
        ]);

        return back()->with('success', 'Tahun ajaran berhasil diperbarui.');
    }

    public function activate(AcademicYear $academicYear): RedirectResponse
    {
        $this->authorize('activate', $academicYear);

        DB::transaction(function () use ($academicYear): void {
            $this->deactivateOtherYearsInScope($academicYear->education_unit_id);
            AcademicYear::query()->whereKey($academicYear->id)->update(['is_active' => true]);
        });

        return back()->with('success', "Tahun ajaran {$academicYear->name} ditetapkan sebagai tahun ajaran aktif.");
    }

    public function storeSemester(StoreSemesterRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $validated = $request->validated();
        $type = $validated['type'];
        $name = $validated['name'] ?? ($type === 'ganjil' ? 'Semester Ganjil' : 'Semester Genap');
        $shouldActivate = (bool) ($validated['is_active'] ?? false);

        DB::transaction(function () use ($academicYear, $type, $name, $validated, $shouldActivate): void {
            if ($shouldActivate) {
                $this->deactivateOtherSemestersInScope($academicYear->education_unit_id);
                $this->deactivateOtherYearsInScope($academicYear->education_unit_id);
                AcademicYear::query()->whereKey($academicYear->id)->update(['is_active' => true]);
            }

            Semester::updateOrCreate(
                [
                    'academic_year_id' => $academicYear->id,
                    'type' => $type,
                ],
                [
                    'name' => $name,
                    'start_date' => $validated['start_date'] ?? null,
                    'end_date' => $validated['end_date'] ?? null,
                    'is_active' => $shouldActivate,
                ]
            );
        });

        return back()->with('success', "{$name} pada tahun ajaran {$academicYear->name} berhasil disimpan.");
    }

    public function activateSemester(Semester $semester): RedirectResponse
    {
        $academicYear = $semester->academicYear;
        $this->authorize('activate', $academicYear);

        DB::transaction(function () use ($semester, $academicYear): void {
            $this->deactivateOtherSemestersInScope($academicYear->education_unit_id);
            $this->deactivateOtherYearsInScope($academicYear->education_unit_id);
            AcademicYear::query()->whereKey($academicYear->id)->update(['is_active' => true]);
            Semester::query()->whereKey($semester->id)->update(['is_active' => true]);
        });

        return back()->with('success', "{$semester->name} ({$academicYear->name}) ditetapkan sebagai semester aktif.");
    }

    public function destroy(AcademicYear $academicYear): RedirectResponse
    {
        $this->authorize('delete', $academicYear);

        if ($academicYear->is_active) {
            return back()->with('error', 'Tahun ajaran yang sedang aktif tidak dapat dihapus.');
        }

        if ($academicYear->hasAcademicDependencies()) {
            return back()->with('error', 'Tahun ajaran tidak dapat dihapus karena masih digunakan oleh data kelas atau riwayat KKM.');
        }

        $academicYear->delete();

        return back()->with('success', 'Tahun ajaran berhasil dihapus.');
    }

    private function deactivateOtherYearsInScope(?int $educationUnitId): void
    {
        AcademicYear::query()
            ->when(
                $educationUnitId === null,
                fn ($query) => $query->whereNull('education_unit_id'),
                fn ($query) => $query->where('education_unit_id', $educationUnitId)
            )
            ->update(['is_active' => false]);
    }

    private function deactivateOtherSemestersInScope(?int $educationUnitId): void
    {
        Semester::query()
            ->whereHas('academicYear', function ($query) use ($educationUnitId): void {
                if ($educationUnitId === null) {
                    $query->whereNull('education_unit_id');
                } else {
                    $query->where('education_unit_id', $educationUnitId);
                }
            })
            ->update(['is_active' => false]);
    }
}
