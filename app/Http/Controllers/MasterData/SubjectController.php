<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreSubjectRequest;
use App\Http\Requests\MasterData\UpdateSubjectRequest;
use App\Http\Requests\MasterData\UpsertSubjectKkmRequest;
use App\Models\AcademicYear;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Subject::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $search = trim((string) $request->string('search'));
        $unitId = (string) $request->string('education_unit_id');
        $status = (string) $request->string('status');

        if ($this->mdmRepository->isLiveMode()) {
            $assignmentsBySubject = $this->mdmRepository->teacherAssignments()->groupBy('subject_id');
            $kkmsBySubject = SubjectKkm::query()
                ->with('academicYear:id,name,is_active')
                ->orderByDesc('academic_year_id')
                ->get()
                ->groupBy('subject_id');

            $items = $this->mdmRepository->subjects()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitId !== '' && $unitId !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitId))
                ->when($search !== '', function ($c) use ($search) {
                    $needle = mb_strtolower($search);

                    return $c->filter(fn (Subject $s): bool => str_contains(mb_strtolower((string) $s->name), $needle)
                        || str_contains(mb_strtolower((string) $s->code), $needle));
                })
                ->when($status === 'active', fn ($c) => $c->where('is_active', true))
                ->when($status === 'inactive', fn ($c) => $c->where('is_active', false))
                ->map(function (Subject $s) use ($assignmentsBySubject, $kkmsBySubject): Subject {
                    $subjectKkms = $kkmsBySubject->get($s->id, collect());
                    $s->setRelation('kkmHistories', $subjectKkms);
                    $s->setAttribute('teacher_assignments_count', $assignmentsBySubject->get($s->id, collect())->count());
                    $s->setAttribute('kkm_histories_count', $subjectKkms->count());

                    return $s;
                })
                ->sortBy(fn (Subject $s): string => sprintf('%04d-%s', (int) $s->education_unit_id, (string) $s->name))
                ->values();

            $page = max(1, $request->integer('page', 1));
            $subjects = new LengthAwarePaginator(
                $items->forPage($page, 10)->values(),
                $items->count(),
                10,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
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

            $subjects = $query->paginate(10)->withQueryString();
        }

        return Inertia::render('master-data/subjects/index', [
            'subjects' => $subjects,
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

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->post('/mata-pelajaran', [
                'kode_mapel' => $validated['code'],
                'nama_mapel' => trim((string) $validated['name']),
                'unit_id' => $unitId,
                'kelompok' => 'wajib',
                'beban_jam' => 2,
                'keterangan' => null,
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'kode_mapel' => 'code',
                    'nama_mapel' => 'name',
                    'unit_id' => 'education_unit_id',
                ], 'code');
            }

            $createdId = (int) ($res['data']['id'] ?? 0);
            $kkmYearId = ! empty($validated['academic_year_id'])
                ? (int) $validated['academic_year_id']
                : $this->mdmRepository->activeAcademicYear()?->id;

            if ($createdId > 0 && $kkmYearId !== null) {
                SubjectKkm::updateOrCreate(
                    [
                        'subject_id' => $createdId,
                        'academic_year_id' => (int) $kkmYearId,
                    ],
                    [
                        'education_unit_id' => $unitId,
                        'kkm' => (float) $validated['default_kkm'],
                        'notes' => 'KKM awal saat pembuatan mata pelajaran',
                    ]
                );
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.subjects.index')
                ->with('success', 'Mata pelajaran berhasil ditambahkan ke MDM.');
        }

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

        if ($this->mdmRepository->isLiveMode()) {
            $subject->load([
                'kkmHistories' => fn ($query) => $query->with('academicYear:id,name,is_active')->orderByDesc('academic_year_id'),
            ]);
            $subject->setAttribute(
                'teacher_assignments_count',
                $this->mdmRepository->teacherAssignments()->where('subject_id', (int) $subject->id)->count()
            );
        } else {
            $subject->load([
                'educationUnit:id,code,name',
                'kkmHistories' => fn ($query) => $query->with('academicYear:id,name,is_active')->orderByDesc('academic_year_id'),
            ])->loadCount('teacherAssignments');
        }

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

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->put('/mata-pelajaran/' . $subject->id, [
                'kode_mapel' => $validated['code'],
                'nama_mapel' => trim((string) $validated['name']),
                'unit_id' => $unitId,
                'kelompok' => $subject->getAttribute('mdm_kelompok') ?? 'wajib',
                'beban_jam' => (int) ($subject->getAttribute('mdm_beban_jam') ?? 2),
                'keterangan' => $subject->getAttribute('mdm_keterangan'),
            ]);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, [
                    'kode_mapel' => 'code',
                    'nama_mapel' => 'name',
                    'unit_id' => 'education_unit_id',
                ], 'code');
            }

            $activeYearId = $this->mdmRepository->activeAcademicYear()?->id;
            if ($activeYearId !== null) {
                SubjectKkm::updateOrCreate(
                    [
                        'subject_id' => $subject->id,
                        'academic_year_id' => (int) $activeYearId,
                    ],
                    [
                        'education_unit_id' => $unitId,
                        'kkm' => (float) $validated['default_kkm'],
                        'notes' => 'Pembaruan KKM mata pelajaran',
                    ]
                );
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('master-data.subjects.index')
                ->with('success', 'Mata pelajaran berhasil diperbarui di MDM.');
        }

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
        $isLive = $this->mdmRepository->isLiveMode();
        $academicYear = $isLive
            ? ($this->mdmRepository->findAcademicYear((int) $validated['academic_year_id']) ?? abort(404))
            : AcademicYear::query()->findOrFail((int) $validated['academic_year_id']);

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

        if ($academicYear->is_active && ! $isLive) {
            $subject->update(['default_kkm' => (float) $validated['kkm']]);
        }

        return back()->with('success', "KKM mata pelajaran {$subject->name} untuk tahun ajaran {$academicYear->name} berhasil disimpan.");
    }

    public function toggleActive(Subject $subject): RedirectResponse
    {
        $this->authorize('update', $subject);

        if ($this->mdmRepository->isLiveMode()) {
            return back()->with('error', 'Data mata pelajaran di MDM tidak memiliki flag nonaktif terpisah.');
        }

        $subject->update([
            'is_active' => ! $subject->is_active,
        ]);

        $statusLabel = $subject->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Mata pelajaran {$subject->name} berhasil {$statusLabel}.");
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $this->authorize('delete', $subject);

        if ($this->mdmRepository->isLiveMode()) {
            $hasAssignments = $this->mdmRepository->teacherAssignments()->where('subject_id', (int) $subject->id)->isNotEmpty();
            $hasGrades = DB::table('grades')->where('subject_id', (int) $subject->id)->exists();
            $hasKkms = SubjectKkm::query()->where('subject_id', (int) $subject->id)->exists();

            if ($hasAssignments || $hasGrades || $hasKkms) {
                return back()->with('error', 'Mata pelajaran tidak dapat dihapus karena sudah digunakan dalam penugasan guru, nilai, atau riwayat KKM.');
            }

            $res = $this->apiService->delete('/mata-pelajaran/' . $subject->id);
            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menghapus mata pelajaran di MDM.');
            }

            $this->mdmRepository->clearCache();

            return back()->with('success', 'Mata pelajaran berhasil dihapus dari MDM.');
        }

        if ($subject->isUsedInAcademics()) {
            return back()->with('error', 'Mata pelajaran tidak dapat dihapus karena sudah digunakan dalam penugasan guru atau riwayat KKM.');
        }

        $subject->delete();

        return back()->with('success', 'Mata pelajaran berhasil dihapus.');
    }
}
