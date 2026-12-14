<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreEducationUnitRequest;
use App\Http\Requests\MasterData\UpdateEducationUnitRequest;
use App\Models\EducationUnit;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EducationUnitController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', EducationUnit::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $search = trim((string) $request->string('search'));
        $level = (string) $request->string('level');
        $status = (string) $request->string('status');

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

        return Inertia::render('master-data/education-units/index', [
            'units' => $query->paginate(10)->withQueryString(),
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

        $educationUnit->loadCount(['teachers', 'classrooms', 'subjects', 'students', 'alumni']);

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

        $educationUnit->update([
            'is_active' => ! $educationUnit->is_active,
        ]);

        $statusLabel = $educationUnit->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Unit pendidikan {$educationUnit->name} berhasil {$statusLabel}.");
    }
}
