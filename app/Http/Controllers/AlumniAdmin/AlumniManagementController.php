<?php

namespace App\Http\Controllers\AlumniAdmin;

use App\Enums\LegalizationStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\StoreAlumnusRequest;
use App\Http\Requests\Alumni\UpdateAlumnusRequest;
use App\Models\AlumniProfileChangeRequest;
use App\Models\Alumnus;
use App\Models\LegalizationRequest;
use App\Models\Student;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyResponse;
use App\Models\User;
use App\Services\AlumniMdmSyncService;
use App\Services\MasterData\MdmRepository;
use App\Support\AlumniQueryBuilder;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AlumniManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Alumnus::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $mdmRepository = app(MdmRepository::class);

        if ($mdmRepository->isLiveMode()) {
            app(AlumniMdmSyncService::class)->syncAllFromMdm(
                $isFoundationAdmin ? null : ($user->education_unit_id ? (int) $user->education_unit_id : null)
            );
        }

        $yearsQuery = Alumnus::query()->whereNotNull('graduation_year');
        if (! $isFoundationAdmin) {
            $yearsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        }

        $graduationYears = $yearsQuery
            ->distinct()
            ->orderByDesc('graduation_year')
            ->pluck('graduation_year')
            ->values();

        $pendingChangeRequests = AlumniProfileChangeRequest::query()
            ->with(['alumnus:id,full_name,nis,education_unit_id,graduation_year', 'alumnus.educationUnit:id,code,name'])
            ->where('status', 'diajukan')
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->whereHas('alumnus', fn ($aq) => $aq->where('education_unit_id', $user->education_unit_id ?? 0))
            )
            ->orderByDesc('created_at')
            ->get();

        $pendingLegalizations = LegalizationRequest::query()
            ->with([
                'alumnus:id,full_name,nis,graduation_year',
                'educationUnit:id,code,name',
                'documentType:id,code,name',
            ])
            ->whereIn('status', [LegalizationStatus::DIAJUKAN->value, LegalizationStatus::DIPROSES->value])
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0)
            )
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $latestTracerPeriod = TracerStudyPeriod::query()
            ->where('is_active', true)
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where(function ($sub) use ($user): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $user->education_unit_id ?? 0);
                })
            )
            ->orderByDesc('id')
            ->first();

        $tracerStats = [
            'active_periods' => TracerStudyPeriod::query()
                ->where('is_active', true)
                ->when(
                    ! $isFoundationAdmin,
                    fn ($q) => $q->where(function ($sub) use ($user): void {
                        $sub->whereNull('education_unit_id')
                            ->orWhere('education_unit_id', $user->education_unit_id ?? 0);
                    })
                )
                ->count(),
            'submitted_responses' => TracerStudyResponse::query()
                ->where('status', 'submitted')
                ->when(
                    ! $isFoundationAdmin,
                    fn ($q) => $q->whereHas('alumnus', fn ($aq) => $aq->where('education_unit_id', $user->education_unit_id ?? 0))
                )
                ->count(),
            'latest_period_id' => $latestTracerPeriod?->id,
            'latest_period_title' => $latestTracerPeriod?->title,
        ];

        return Inertia::render('alumni-admin/index', [
            'alumni' => AlumniQueryBuilder::build($request)->paginate(15)->withQueryString(),
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'graduationYears' => $graduationYears,
            'pendingChangeRequests' => $pendingChangeRequests,
            'pendingLegalizations' => $pendingLegalizations,
            'tracerStats' => $tracerStats,
            'filters' => [
                'search' => (string) $request->string('search'),
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'graduation_year' => (string) $request->string('graduation_year'),
                'account_status' => (string) $request->string('account_status', 'all'),
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'isLiveMdm' => $mdmRepository->isLiveMode(),
        ]);
    }

    public function syncMdm(Request $request): RedirectResponse
    {
        $this->authorize('create', Alumnus::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $count = app(AlumniMdmSyncService::class)->syncAllFromMdm(
            $isFoundationAdmin ? null : ($user->education_unit_id ? (int) $user->education_unit_id : null),
            forceRefresh: true
        );

        return back()->with('success', "Berhasil menarik dan menyinkronkan {$count} data alumni / siswa lulus dari Master Data MDM.");
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Alumnus::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $repo = app(MdmRepository::class);

        if ($repo->isLiveMode()) {
            $convertedStudentIds = Alumnus::query()->whereNotNull('student_id')->pluck('student_id')->all();
            $graduatedStudents = $repo->students()
                ->where('status', StudentStatus::LULUS->value)
                ->reject(fn (Student $s): bool => in_array((int) $s->id, $convertedStudentIds, true))
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->sortBy('full_name')
                ->values();
        } else {
            $graduatedStudents = Student::query()
                ->with(['educationUnit:id,code,name', 'classroom:id,name,academic_year', 'entryAcademicYear:id,name'])
                ->where('status', StudentStatus::LULUS->value)
                ->whereDoesntHave('alumnus')
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->orderBy('full_name')
                ->get([
                    'id',
                    'education_unit_id',
                    'classroom_id',
                    'entry_academic_year_id',
                    'nis',
                    'nisn',
                    'full_name',
                    'gender',
                    'birth_place',
                    'birth_date',
                    'address',
                    'phone',
                    'email',
                    'enrolled_at',
                    'left_at',
                ]);
        }

        return Inertia::render('alumni-admin/form', [
            'units' => MasterDataScope::accessibleUnits($user),
            'isFoundationAdmin' => $isFoundationAdmin,
            'alumnus' => null,
            'graduatedStudents' => $graduatedStudents,
        ]);
    }

    public function store(StoreAlumnusRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = $request->targetUnitId();

        if (! empty($validated['student_id'])) {
            $repo = app(MdmRepository::class);
            $student = $repo->isLiveMode()
                ? ($repo->findStudent((int) $validated['student_id']) ?? abort(404))
                : Student::query()->findOrFail((int) $validated['student_id']);
            if (! MasterDataScope::isFoundationAdmin($request->user()) && (int) $student->education_unit_id !== $unitId) {
                abort(403, 'Siswa tersebut berada di luar unit pendidikan Anda.');
            }
        }

        $alumnus = Alumnus::create([
            'education_unit_id' => $unitId,
            'student_id' => $validated['student_id'] ?? null,
            'full_name' => trim($validated['full_name']),
            'nis' => $validated['nis'] ?? null,
            'nisn' => $validated['nisn'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'birth_place' => $validated['birth_place'] ?? null,
            'birth_date' => $validated['birth_date'] ?? null,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'entry_year' => $validated['entry_year'] ?? null,
            'graduation_year' => $validated['graduation_year'],
            'last_class_name' => $validated['last_class_name'] ?? null,
            'education_history' => $validated['education_history'] ?? null,
            'current_activity' => $validated['current_activity'] ?? null,
            'job_title' => $validated['job_title'] ?? null,
            'institution_name' => $validated['institution_name'] ?? null,
            'alumni_status' => $validated['alumni_status'] ?? 'aktif',
        ]);

        return redirect()
            ->route('alumni-admin.show', $alumnus)
            ->with('success', "Data alumni {$alumnus->full_name} berhasil ditambahkan.");
    }

    public function convertStudent(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('create', Alumnus::class);

        $user = $request->user();
        if (! MasterDataScope::isFoundationAdmin($user) && (int) $user->education_unit_id !== (int) $student->education_unit_id) {
            abort(403, 'Anda hanya dapat mengonversi siswa dari unit pendidikan Anda sendiri.');
        }

        if ($student->alumnus !== null) {
            return redirect()
                ->route('alumni-admin.show', $student->alumnus)
                ->with('error', 'Siswa ini sudah tercatat dalam data alumni (mencegah data ganda).');
        }

        $student->load(['classroom', 'entryAcademicYear', 'educationUnit']);

        $graduationYear = $student->left_at?->format('Y') ?? now()->format('Y');
        $entryYear = $student->enrolled_at?->format('Y')
            ?? ($student->entryAcademicYear ? substr($student->entryAcademicYear->name, 0, 4) : null);

        $emailForAlumnus = null;
        if ($student->email !== null && ! Alumnus::query()->where('email', $student->email)->exists()) {
            $emailForAlumnus = $student->email;
        }

        $alumnus = Alumnus::create([
            'student_id' => $student->id,
            'education_unit_id' => $student->education_unit_id,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'full_name' => $student->full_name,
            'gender' => $student->gender,
            'birth_place' => $student->birth_place,
            'birth_date' => $student->birth_date,
            'address' => $student->address,
            'phone' => $student->phone,
            'email' => $emailForAlumnus,
            'entry_year' => $entryYear,
            'graduation_year' => $graduationYear,
            'last_class_name' => $student->classroom?->name,
            'education_history' => $student->classroom
                ? "{$student->educationUnit?->name} — Kelas terakhir {$student->classroom->name} ({$student->classroom->academic_year})"
                : $student->educationUnit?->name,
            'alumni_status' => 'aktif',
        ]);

        return redirect()
            ->route('alumni-admin.show', $alumnus)
            ->with('success', "Siswa {$student->full_name} berhasil dikonversi menjadi data alumni.");
    }

    public function show(Request $request, Alumnus $alumnus): Response
    {
        $this->authorize('view', $alumnus);

        $alumnus->load([
            'educationUnit:id,code,name,level',
            'user:id,name,username,email,is_active',
            'student:id,nis,nisn,full_name,status,classroom_id',
            'student.classroom:id,name,academic_year',
            'legalizationRequests.documentType:id,code,name',
            'profileChangeRequests.reviewer:id,name',
        ]);

        $canManageAccount = $request->user()->can('manageAccount', $alumnus);
        $availableUsers = [];

        if ($canManageAccount && $alumnus->user_id === null) {
            $repo = app(MdmRepository::class);
            if ($repo->isLiveMode()) {
                $linkedIds = Alumnus::query()->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
                $availableUsers = $repo->users()
                    ->filter(fn (User $u): bool => $u->roleSlug() === UserRole::ALUMNI->value
                        && ! in_array((int) $u->id, $linkedIds, true)
                        && ($u->education_unit_id === null || (int) $u->education_unit_id === (int) $alumnus->education_unit_id))
                    ->sortBy('name')
                    ->map(fn (User $u): array => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'username' => $u->username,
                        'email' => $u->email,
                    ])
                    ->values()
                    ->all();
            } else {
                $availableUsers = User::query()
                    ->whereHas('role', fn ($q) => $q->where('name', UserRole::ALUMNI->value))
                    ->whereDoesntHave('alumnus')
                    ->where(function ($q) use ($alumnus): void {
                        $q->whereNull('education_unit_id')
                            ->orWhere('education_unit_id', $alumnus->education_unit_id);
                    })
                    ->orderBy('name')
                    ->get(['id', 'name', 'username', 'email']);
            }
        }

        return Inertia::render('alumni-admin/show', [
            'alumnus' => $alumnus,
            'canManage' => $request->user()->can('update', $alumnus),
            'canManageAccount' => $canManageAccount,
            'availableUsers' => $availableUsers,
            'accountSetupInfo' => $request->session()->get('account_setup_info'),
        ]);
    }

    public function edit(Request $request, Alumnus $alumnus): Response
    {
        $this->authorize('update', $alumnus);

        $user = $request->user();

        return Inertia::render('alumni-admin/form', [
            'units' => MasterDataScope::accessibleUnits($user),
            'isFoundationAdmin' => MasterDataScope::isFoundationAdmin($user),
            'alumnus' => $alumnus->load('educationUnit:id,code,name'),
            'graduatedStudents' => [],
        ]);
    }

    public function update(UpdateAlumnusRequest $request, Alumnus $alumnus): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : $alumnus->education_unit_id
        );

        DB::transaction(function () use ($validated, $unitId, $alumnus): void {
            $alumnus->update([
                'education_unit_id' => $unitId,
                'full_name' => trim($validated['full_name']),
                'nis' => $validated['nis'] ?? null,
                'nisn' => $validated['nisn'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'entry_year' => $validated['entry_year'] ?? null,
                'graduation_year' => $validated['graduation_year'],
                'last_class_name' => $validated['last_class_name'] ?? null,
                'education_history' => $validated['education_history'] ?? null,
                'current_activity' => $validated['current_activity'] ?? null,
                'job_title' => $validated['job_title'] ?? null,
                'institution_name' => $validated['institution_name'] ?? null,
                'alumni_status' => $validated['alumni_status'] ?? $alumnus->alumni_status,
            ]);

            if ($alumnus->user !== null && $alumnus->user->master_data_id === null && ! app(MdmRepository::class)->isLiveMode()) {
                $alumnus->user->update(['education_unit_id' => $unitId]);
            }
        });

        return redirect()
            ->route('alumni-admin.show', $alumnus)
            ->with('success', 'Data alumni berhasil diperbarui.');
    }

    public function reviewProfileChange(Request $request, AlumniProfileChangeRequest $changeRequest): RedirectResponse
    {
        $alumnus = $changeRequest->alumnus;
        $this->authorize('update', $alumnus);

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'admin_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($changeRequest->status !== 'diajukan') {
            return back()->with('error', 'Pengajuan perubahan ini sudah diproses sebelumnya.');
        }

        $allowedFields = ['full_name', 'nis', 'nisn', 'graduation_year', 'last_class_name', 'birth_place'];

        DB::transaction(function () use ($changeRequest, $alumnus, $validated, $request, $allowedFields): void {
            if ($validated['decision'] === 'disetujui' && in_array($changeRequest->field_name, $allowedFields, true)) {
                $alumnus->update([
                    $changeRequest->field_name => $changeRequest->requested_value,
                ]);
            }

            $changeRequest->update([
                'status' => $validated['decision'],
                'admin_notes' => $validated['admin_notes'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('success', 'Pengajuan perubahan data administratif alumni telah ditinjau.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Alumnus::class);

        $records = AlumniQueryBuilder::build($request)->get();

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'NIS',
                'NISN',
                'Nama Lengkap',
                'Unit Pendidikan Asal',
                'Tahun Masuk',
                'Tahun Lulus',
                'Kelas Terakhir',
                'Status Alumni',
                'Aktivitas / Pekerjaan',
                'Instansi / Perusahaan',
                'Telepon',
                'Email',
                'Status Akun Login',
            ]);

            foreach ($records as $row) {
                $accountLabel = $row->user === null
                    ? 'Belum Ada Akun'
                    : ($row->user->is_active ? 'Aktif' : 'Nonaktif');

                fputcsv($handle, [
                    $row->nis,
                    $row->nisn,
                    $row->full_name,
                    $row->educationUnit?->name,
                    $row->entry_year,
                    $row->graduation_year,
                    $row->last_class_name,
                    $row->alumni_status,
                    $row->current_activity,
                    $row->institution_name,
                    $row->phone,
                    $row->email,
                    $accountLabel,
                ]);
            }

            fclose($handle);
        }, 'data-alumni-putra-harapan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
