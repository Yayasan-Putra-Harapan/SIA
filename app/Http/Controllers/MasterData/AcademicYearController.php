<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreAcademicYearRequest;
use App\Http\Requests\MasterData\StoreSemesterRequest;
use App\Http\Requests\MasterData\UpdateAcademicYearRequest;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AcademicYear::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitFilter = (string) $request->string('education_unit_id');
        $status = (string) $request->string('status');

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

        return Inertia::render('master-data/academic-years/index', [
            'academicYears' => $query->paginate(10)->withQueryString(),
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
