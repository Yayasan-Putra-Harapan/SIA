<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreSubjectRequest;
use App\Http\Requests\MasterData\UpdateSubjectRequest;
use App\Http\Requests\MasterData\UpsertSubjectKkmRequest;
use App\Models\AcademicYear;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Subject::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitId = (string) $request->string('education_unit_id');
        $status = (string) $request->string('status');

        $query = Subject::query()
            ->with([
                'educationUnit:id,code,name',
                'kkmHistories' => fn ($kkmQuery) => $kkmQuery->with('academicYear:id,name,is_active')->orderByDesc('academic_year_id'),
            ])
            ->withCount(['teacherAssignments', 'kkmHistories'])
            ->orderBy('education_unit_id')
            ->orderBy('name');

        if (! $isFoundationAdmin) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($unitId !== '' && $unitId !== 'all') {
            $query->where('education_unit_id', (int) $unitId);
        }

        if ($search !== '') {
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return Inertia::render('master-data/subjects/index', [
            'subjects' => $query->paginate(10)->withQueryString(),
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
        $this->authorize('create', Subject::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        return Inertia::render('master-data/subjects/form', [
            'subject' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
        ]);
    }

    public function store(StoreSubjectRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        DB::transaction(function () use ($validated, $unitId): void {
            $subject = Subject::create([
                'education_unit_id' => $unitId,
                'code' => $validated['code'],
                'name' => trim($validated['name']),
                'default_kkm' => (float) $validated['default_kkm'],
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($validated['academic_year_id'])) {
                SubjectKkm::updateOrCreate(
                    [
                        'subject_id' => $subject->id,
                        'academic_year_id' => (int) $validated['academic_year_id'],
                    ],
                    [
                        'education_unit_id' => $unitId,
                        'kkm' => (float) $validated['default_kkm'],
                        'notes' => 'KKM awal saat pembuatan mata pelajaran',
                    ]
                );
            }
        });

        return redirect()
            ->route('master-data.subjects.index')
            ->with('success', 'Mata pelajaran berhasil ditambahkan.');
    }

    public function show(Request $request, Subject $subject): Response
    {
        $this->authorize('view', $subject);

        $subject->load([
            'educationUnit:id,code,name',
            'kkmHistories' => fn ($query) => $query->with('academicYear:id,name,is_active')->orderByDesc('academic_year_id'),
        ])->loadCount('teacherAssignments');

        return Inertia::render('master-data/subjects/show', [
            'subject' => $subject,
            'academicYears' => MasterDataScope::accessibleAcademicYears($request->user()),
        ]);
    }

    public function edit(Request $request, Subject $subject): Response
    {
        $this->authorize('update', $subject);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        return Inertia::render('master-data/subjects/form', [
            'subject' => $subject,
            'units' => MasterDataScope::accessibleUnits($user),
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $subject->education_unit_id,
        ]);
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : $subject->education_unit_id
        );

        $subject->update([
            'education_unit_id' => $unitId,
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'default_kkm' => (float) $validated['default_kkm'],
            'is_active' => $validated['is_active'] ?? $subject->is_active,
        ]);

        return redirect()
            ->route('master-data.subjects.index')
            ->with('success', 'Mata pelajaran berhasil diperbarui.');
    }

    public function upsertKkm(UpsertSubjectKkmRequest $request, Subject $subject): RedirectResponse
    {
        $validated = $request->validated();
        $academicYear = AcademicYear::query()->findOrFail((int) $validated['academic_year_id']);

        if (
            $academicYear->education_unit_id !== null
            && (int) $academicYear->education_unit_id !== (int) $subject->education_unit_id
        ) {
            return back()->with('error', 'Tahun ajaran yang dipilih tidak sesuai dengan unit mata pelajaran.');
        }

        SubjectKkm::updateOrCreate(
            [
                'subject_id' => $subject->id,
                'academic_year_id' => $academicYear->id,
            ],
            [
                'education_unit_id' => $subject->education_unit_id,
                'kkm' => (float) $validated['kkm'],
                'notes' => $validated['notes'] ?? null,
            ]
        );

        if ($academicYear->is_active) {
            $subject->update(['default_kkm' => (float) $validated['kkm']]);
        }

        return back()->with('success', "KKM mata pelajaran {$subject->name} untuk tahun ajaran {$academicYear->name} berhasil disimpan.");
    }

    public function toggleActive(Subject $subject): RedirectResponse
    {
        $this->authorize('update', $subject);

        $subject->update([
            'is_active' => ! $subject->is_active,
        ]);

        $statusLabel = $subject->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Mata pelajaran {$subject->name} berhasil {$statusLabel}.");
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $this->authorize('delete', $subject);

        if ($subject->isUsedInAcademics()) {
            return back()->with('error', 'Mata pelajaran tidak dapat dihapus karena sudah digunakan dalam penugasan guru atau riwayat KKM.');
        }

        $subject->delete();

        return back()->with('success', 'Mata pelajaran berhasil dihapus.');
    }
}
