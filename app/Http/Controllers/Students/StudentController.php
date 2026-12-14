<?php

namespace App\Http\Controllers\Students;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\StoreStudentRequest;
use App\Http\Requests\Students\UpdateStudentRequest;
use App\Http\Requests\Students\UpdateStudentStatusRequest;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentStatusHistory;
use App\Models\User;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use App\Support\StudentQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $canManage = $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $classrooms = $this->mdmRepository->classrooms();
            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classrooms = $classrooms->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($user->hasRole(UserRole::GURU)) {
                $assignedIds = $user->assignedClassroomIds();
                $classrooms = $classrooms->whereIn('id', $assignedIds !== [] ? $assignedIds : [0]);
            }
            $classrooms = $classrooms->sortBy('name')->values();
            $students = StudentQueryBuilder::paginateFromMdm($request, 10);
        } else {
            $classroomsQuery = Classroom::query()
                ->with('educationUnit:id,code')
                ->orderBy('name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($user->hasRole(UserRole::GURU)) {
                $assignedIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
                $classroomsQuery->whereIn('id', $assignedIds !== [] ? $assignedIds : [0]);
            }
            $classrooms = $classroomsQuery->get(['id', 'education_unit_id', 'name', 'academic_year']);
            $students = StudentQueryBuilder::build($request)->paginate(10)->withQueryString();
        }

        return Inertia::render('students/index', [
            'students' => $students,
            'units' => $canManage ? MasterDataScope::accessibleUnits($user) : [],
            'classrooms' => $classrooms,
            'academicYears' => $canManage ? MasterDataScope::accessibleAcademicYears($user) : [],
            'statuses' => $this->statusOptions(),
            'filters' => [
                'search' => (string) $request->string('search'),
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'classroom_id' => (string) $request->string('classroom_id'),
                'entry_academic_year_id' => (string) $request->string('entry_academic_year_id'),
                'status' => (string) $request->string('status'),
                'sort_by' => (string) $request->string('sort_by', 'full_name'),
                'sort_dir' => (string) $request->string('sort_dir', 'asc'),
            ],
            'canManage' => $canManage,
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Student::class);

        return Inertia::render('students/form', $this->formProps($request));
    }

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        if ($this->mdmRepository->isLiveMode()) {
            $payload = $this->buildMdmStudentPayload($validated, $unitId);
            $res = $this->apiService->post('/siswa', $payload);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, $this->mdmStudentFieldMap(), 'nisn');
            }

            $createdId = (int) ($res['data']['id'] ?? 0);

            if ($createdId > 0 && ! empty($validated['classroom_id'])) {
                $plotRes = $this->apiService->post('/kelas/' . (int) $validated['classroom_id'] . '/siswa', [
                    'siswa_ids' => [$createdId],
                    'tanggal_masuk' => $validated['enrolled_at'] ?? now()->toDateString(),
                    'keterangan' => 'Penempatan awal siswa',
                ]);

                if (! ($plotRes['ok'] ?? false)) {
                    $this->mdmRepository->clearCache();
                    throw ValidationException::withMessages([
                        'classroom_id' => ['Siswa tersimpan di MDM, namun gagal menempatkan ke kelas: ' . ($plotRes['server_message'] ?? $plotRes['message'] ?? 'Kesalahan server MDM.')],
                    ]);
                }
            }

            if ($createdId > 0) {
                StudentStatusHistory::create([
                    'student_id' => $createdId,
                    'previous_status' => null,
                    'new_status' => $validated['status'],
                    'changed_by' => $request->user()?->id,
                    'reason' => 'Pendaftaran awal data siswa',
                    'effective_date' => $validated['enrolled_at'] ?? now()->toDateString(),
                ]);
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('students.index')
                ->with('success', 'Data siswa berhasil ditambahkan dan disinkronkan ke MDM.');
        }

        DB::transaction(function () use ($validated, $unitId, $request): void {
            $student = Student::create([
                'education_unit_id' => $unitId,
                'classroom_id' => $validated['classroom_id'] ?? null,
                'entry_academic_year_id' => $validated['entry_academic_year_id'] ?? null,
                'full_name' => trim($validated['full_name']),
                'nis' => trim((string) $validated['nis']),
                'nisn' => $validated['nisn'] ?? null,
                'gender' => $validated['gender'],
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'status' => $validated['status'],
                'enrolled_at' => $validated['enrolled_at'] ?? null,
                'left_at' => $validated['left_at'] ?? null,
            ]);

            $this->syncGuardian($student, $validated);

            StudentStatusHistory::create([
                'student_id' => $student->id,
                'previous_status' => null,
                'new_status' => $student->status,
                'changed_by' => $request->user()->id,
                'reason' => 'Pendaftaran awal data siswa',
                'effective_date' => $student->enrolled_at?->format('Y-m-d') ?? now()->toDateString(),
            ]);
        });

        return redirect()
            ->route('students.index')
            ->with('success', 'Data siswa berhasil ditambahkan.');
    }

    public function show(Request $request, Student $student): Response
    {
        $this->authorize('view', $student);

        $isLive = $this->mdmRepository->isLiveMode();
        $student->load('statusHistories.changedByUser:id,name');
        if (! $isLive) {
            $student->load([
                'educationUnit:id,code,name',
                'classroom:id,name,grade_level,academic_year',
                'entryAcademicYear:id,name',
                'user:id,name,username,email,is_active',
                'guardian',
            ]);
        }

        $canManage = $request->user()->can('update', $student);
        $availableUsers = [];

        if (! $isLive && $canManage && $student->user_id === null) {
            $availableUsers = User::query()
                ->whereHas('role', fn ($q) => $q->where('name', UserRole::SISWA->value))
                ->whereDoesntHave('student')
                ->where(function ($q) use ($student): void {
                    $q->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $student->education_unit_id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'username', 'email']);
        }

        return Inertia::render('students/show', [
            'student' => $student,
            'statuses' => $this->statusOptions(),
            'canManage' => $canManage,
            'mdmManaged' => $isLive,
            'availableUsers' => $availableUsers,
            'accountSetupInfo' => $request->session()->get('account_setup_info'),
        ]);
    }

    public function edit(Request $request, Student $student): Response
    {
        $this->authorize('update', $student);

        if (! $this->mdmRepository->isLiveMode()) {
            $student->load('guardian');
        }

        return Inertia::render('students/form', array_merge(
            $this->formProps($request, $student),
            ['student' => $student]
        ));
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $validated = $request->validated();
        $unitId = MasterDataScope::resolveTargetUnitId(
            $request->user(),
            isset($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : $student->education_unit_id
        );

        $previousStatus = $student->status;

        if ($this->mdmRepository->isLiveMode()) {
            $payload = $this->buildMdmStudentPayload($validated, $unitId, $student);
            $res = $this->apiService->put('/siswa/' . $student->id, $payload);

            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, $this->mdmStudentFieldMap(), 'nisn');
            }

            $this->syncMdmGuardianOnUpdate($student, $validated);

            $oldClassroomId = $student->classroom_id !== null ? (int) $student->classroom_id : null;
            $newClassroomId = ! empty($validated['classroom_id']) ? (int) $validated['classroom_id'] : null;

            if ($oldClassroomId !== $newClassroomId) {
                if ($oldClassroomId !== null) {
                    $this->apiService->delete("/kelas/{$oldClassroomId}/siswa/{$student->id}");
                }

                if ($newClassroomId !== null) {
                    $plotRes = $this->apiService->post("/kelas/{$newClassroomId}/siswa", [
                        'siswa_ids' => [$student->id],
                        'tanggal_masuk' => $validated['enrolled_at'] ?? now()->toDateString(),
                        'keterangan' => 'Perubahan penempatan kelas siswa',
                    ]);

                    if (! ($plotRes['ok'] ?? false)) {
                        $this->mdmRepository->clearCache();
                        throw ValidationException::withMessages([
                            'classroom_id' => ['Data siswa diperbarui di MDM, namun gagal memindahkan kelas: ' . ($plotRes['server_message'] ?? $plotRes['message'] ?? 'Kesalahan server MDM.')],
                        ]);
                    }
                }
            }

            if ($previousStatus !== $validated['status']) {
                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $validated['status'],
                    'changed_by' => $request->user()?->id,
                    'reason' => $validated['status_reason'] ?? 'Perubahan status melalui form edit siswa',
                    'effective_date' => now()->toDateString(),
                ]);
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('students.show', $student->id)
                ->with('success', 'Data siswa berhasil diperbarui dan disinkronkan ke MDM.');
        }

        DB::transaction(function () use ($validated, $unitId, $student, $previousStatus, $request): void {
            $student->update([
                'education_unit_id' => $unitId,
                'classroom_id' => $validated['classroom_id'] ?? null,
                'entry_academic_year_id' => $validated['entry_academic_year_id'] ?? null,
                'full_name' => trim($validated['full_name']),
                'nis' => trim((string) $validated['nis']),
                'nisn' => $validated['nisn'] ?? null,
                'gender' => $validated['gender'],
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'status' => $validated['status'],
                'enrolled_at' => $validated['enrolled_at'] ?? null,
                'left_at' => $validated['left_at'] ?? null,
            ]);

            $this->syncGuardian($student, $validated);

            if ($previousStatus !== $student->status) {
                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $student->status,
                    'changed_by' => $request->user()->id,
                    'reason' => $validated['status_reason'] ?? 'Perubahan status melalui form edit siswa',
                    'effective_date' => now()->toDateString(),
                ]);
            }
        });

        return redirect()
            ->route('students.show', $student)
            ->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function updateStatus(UpdateStudentStatusRequest $request, Student $student): RedirectResponse
    {
        $validated = $request->validated();
        $previousStatus = $student->status;
        $newStatus = $validated['status'];

        if ($previousStatus === $newStatus) {
            return back()->with('error', 'Status baru sama dengan status saat ini.');
        }

        if ($this->mdmRepository->isLiveMode()) {
            $payload = $this->buildMdmStudentPayloadFromExisting($student, $newStatus);
            $res = $this->apiService->put('/siswa/' . $student->id, $payload);

            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal memperbarui status siswa di server MDM.');
            }

            StudentStatusHistory::create([
                'student_id' => $student->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'changed_by' => $request->user()?->id,
                'reason' => $validated['reason'] ?? null,
                'effective_date' => $validated['effective_date'] ?? now()->toDateString(),
            ]);

            $this->mdmRepository->clearCache();

            return back()->with('success', "Status siswa {$student->full_name} berhasil diperbarui.");
        }

        DB::transaction(function () use ($student, $previousStatus, $newStatus, $validated, $request): void {
            $updateData = ['status' => $newStatus];

            if ($newStatus !== StudentStatus::AKTIF->value && $student->left_at === null) {
                $updateData['left_at'] = $validated['effective_date'] ?? now()->toDateString();
            }

            $student->update($updateData);

            StudentStatusHistory::create([
                'student_id' => $student->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'changed_by' => $request->user()->id,
                'reason' => $validated['reason'] ?? null,
                'effective_date' => $validated['effective_date'] ?? now()->toDateString(),
            ]);
        });

        return back()->with('success', "Status siswa {$student->full_name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('delete', $student);

        if ($student->statusEnum()->isHistoricalProtected()) {
            return back()->with('error', 'Data siswa yang berstatus Lulus atau Pindah tidak dapat dihapus demi menjaga arsip riwayat akademik.');
        }

        if ($this->mdmRepository->isLiveMode()) {
            $hasAcademicData = DB::table('grades')->where('student_id', $student->id)->exists()
                || DB::table('attendances')->where('student_id', $student->id)->exists()
                || DB::table('report_cards')->where('student_id', $student->id)->exists();

            if ($hasAcademicData) {
                $res = $this->apiService->put(
                    '/siswa/' . $student->id,
                    $this->buildMdmStudentPayloadFromExisting($student, StudentStatus::TIDAK_AKTIF->value)
                );

                if (! ($res['ok'] ?? false)) {
                    return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menonaktifkan siswa di MDM.');
                }

                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => $student->status,
                    'new_status' => StudentStatus::TIDAK_AKTIF->value,
                    'changed_by' => $request->user()?->id,
                    'reason' => 'Siswa dinonaktifkan (memiliki riwayat nilai/absensi/rapor)',
                    'effective_date' => now()->toDateString(),
                ]);

                $this->mdmRepository->clearCache();

                return redirect()
                    ->route('students.index')
                    ->with('success', "Data siswa {$student->full_name} dinonaktifkan karena memiliki riwayat akademik.");
            }

            $res = $this->apiService->delete('/siswa/' . $student->id);
            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menghapus siswa dari MDM.');
            }

            $this->mdmRepository->clearCache();

            return redirect()
                ->route('students.index')
                ->with('success', "Data siswa {$student->full_name} berhasil dihapus dari MDM.");
        }

        DB::transaction(function () use ($student, $request): void {
            if ($student->status === StudentStatus::AKTIF->value) {
                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => $student->status,
                    'new_status' => StudentStatus::TIDAK_AKTIF->value,
                    'changed_by' => $request->user()->id,
                    'reason' => 'Siswa dinonaktifkan dan diarsipkan',
                    'effective_date' => now()->toDateString(),
                ]);
                $student->update(['status' => StudentStatus::TIDAK_AKTIF->value]);
            }

            if ($student->user !== null) {
                $student->user->update(['is_active' => false]);
            }

            $student->delete();
        });

        return redirect()
            ->route('students.index')
            ->with('success', "Data siswa {$student->full_name} berhasil dinonaktifkan dan diarsipkan.");
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncGuardian(Student $student, array $validated): void
    {
        $hasGuardianInput = ! empty($validated['father_name'])
            || ! empty($validated['mother_name'])
            || ! empty($validated['guardian_name'])
            || ! empty($validated['parent_phone'])
            || ! empty($validated['parent_address']);

        if (! $hasGuardianInput && $student->guardian === null) {
            return;
        }

        StudentGuardian::updateOrCreate(
            ['student_id' => $student->id],
            [
                'father_name' => $validated['father_name'] ?? null,
                'mother_name' => $validated['mother_name'] ?? null,
                'guardian_name' => $validated['guardian_name'] ?? null,
                'phone' => $validated['parent_phone'] ?? null,
                'address' => $validated['parent_address'] ?? null,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request, ?Student $editingStudent = null): array
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $classrooms = $this->mdmRepository->classrooms()
                ->filter(fn (Classroom $c): bool => ($c->is_active || ($editingStudent && (int) $c->id === (int) $editingStudent->classroom_id))
                    && ($isFoundationAdmin || (int) $c->education_unit_id === (int) ($user->education_unit_id ?? 0)))
                ->sortBy('name')
                ->map(fn (Classroom $c): array => [
                    'id' => $c->id,
                    'education_unit_id' => $c->education_unit_id,
                    'academic_year_id' => $c->academic_year_id,
                    'name' => $c->name,
                    'academic_year' => $c->academic_year,
                ])
                ->values();
        } else {
            $classroomsQuery = Classroom::query()
                ->where('is_active', true)
                ->orderBy('name');

            if (! $isFoundationAdmin) {
                $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            }

            $classrooms = $classroomsQuery->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']);
        }

        return [
            'student' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'classrooms' => $classrooms,
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'statuses' => $this->statusOptions(),
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
            'mdmLiveMode' => $isLive,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildMdmStudentPayload(array $validated, int $unitId, ?Student $existing = null): array
    {
        $angkatan = $existing?->getAttribute('mdm_angkatan') ?? (int) now()->format('Y');
        if (! empty($validated['entry_academic_year_id'])) {
            $year = $this->mdmRepository->findAcademicYear((int) $validated['entry_academic_year_id']);
            if ($year !== null && preg_match('/^(\d{4})/', (string) $year->name, $m) === 1) {
                $angkatan = (int) $m[1];
            }
        }

        return [
            'nisn' => $validated['nisn'] ?? $existing?->getAttribute('mdm_raw_nisn') ?? $existing?->nisn,
            'nis' => $validated['nis'] ?? null,
            'nik' => $existing?->getAttribute('mdm_nik'),
            'nama_lengkap' => trim((string) $validated['full_name']),
            'nama_panggilan' => $existing?->getAttribute('mdm_nama_panggilan'),
            'jenis_kelamin' => $validated['gender'],
            'tempat_lahir' => $validated['birth_place'] ?? $existing?->birth_place ?? 'Purwokerto',
            'tanggal_lahir' => $validated['birth_date'] ?? $existing?->birth_date?->format('Y-m-d') ?? '2010-01-01',
            'agama' => $validated['religion'] ?? null,
            'unit_id' => $unitId,
            'orang_tua_id' => $existing?->getAttribute('mdm_orang_tua_id'),
            'no_hp' => $validated['phone'] ?? null,
            'alamat' => $validated['address'] ?? $existing?->address ?? '-',
            'angkatan' => $angkatan,
            'status' => $this->toMdmStudentStatus((string) $validated['status']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMdmStudentPayloadFromExisting(Student $student, string $localStatus): array
    {
        return [
            'nisn' => $student->getAttribute('mdm_raw_nisn') ?? $student->nisn,
            'nis' => $student->nis,
            'nik' => $student->getAttribute('mdm_nik'),
            'nama_lengkap' => $student->full_name,
            'nama_panggilan' => $student->getAttribute('mdm_nama_panggilan'),
            'jenis_kelamin' => $student->gender ?? 'L',
            'tempat_lahir' => $student->birth_place ?? 'Purwokerto',
            'tanggal_lahir' => $student->birth_date?->format('Y-m-d') ?? '2010-01-01',
            'agama' => $student->religion,
            'unit_id' => (int) $student->education_unit_id,
            'orang_tua_id' => $student->getAttribute('mdm_orang_tua_id'),
            'no_hp' => $student->phone,
            'alamat' => $student->address ?? '-',
            'angkatan' => (int) ($student->getAttribute('mdm_angkatan') ?? now()->format('Y')),
            'status' => $this->toMdmStudentStatus($localStatus),
        ];
    }

    private function toMdmStudentStatus(string $localStatus): string
    {
        return match ($localStatus) {
            StudentStatus::PINDAH->value => 'mutasi',
            StudentStatus::TIDAK_AKTIF->value => 'keluar',
            StudentStatus::LULUS->value => 'lulus',
            StudentStatus::KELUAR->value => 'keluar',
            default => 'aktif',
        };
    }

    /**
     * @return array<string, string>
     */
    private function mdmStudentFieldMap(): array
    {
        return [
            'nama_lengkap' => 'full_name',
            'jenis_kelamin' => 'gender',
            'tempat_lahir' => 'birth_place',
            'tanggal_lahir' => 'birth_date',
            'agama' => 'religion',
            'unit_id' => 'education_unit_id',
            'no_hp' => 'phone',
            'alamat' => 'address',
            'angkatan' => 'entry_academic_year_id',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncMdmGuardianOnUpdate(Student $student, array $validated): void
    {
        $orangTuaId = $student->getAttribute('mdm_orang_tua_id');
        if (! is_numeric($orangTuaId) || (int) $orangTuaId <= 0) {
            return;
        }

        $hasGuardianInput = ! empty($validated['father_name'])
            || ! empty($validated['mother_name'])
            || ! empty($validated['guardian_name'])
            || ! empty($validated['parent_phone'])
            || ! empty($validated['parent_address']);

        if (! $hasGuardianInput) {
            return;
        }

        $otRes = $this->apiService->get('/orang-tua/' . (int) $orangTuaId);
        $rawOt = $otRes['items'][0] ?? null;
        if (! is_array($rawOt)) {
            return;
        }

        $this->apiService->put('/orang-tua/' . (int) $orangTuaId, [
            'no_kk' => $rawOt['no_kk'] ?? null,
            'nik_ayah' => $rawOt['nik_ayah'] ?? null,
            'nama_ayah' => $validated['father_name'] ?? ($rawOt['nama_ayah'] ?? null),
            'pekerjaan_ayah' => $rawOt['pekerjaan_ayah'] ?? null,
            'penghasilan_ayah' => $rawOt['penghasilan_ayah'] ?? null,
            'nik_ibu' => $rawOt['nik_ibu'] ?? null,
            'nama_ibu' => $validated['mother_name'] ?? ($rawOt['nama_ibu'] ?? null),
            'pekerjaan_ibu' => $rawOt['pekerjaan_ibu'] ?? null,
            'penghasilan_ibu' => $rawOt['penghasilan_ibu'] ?? null,
            'nama_wali' => $validated['guardian_name'] ?? ($rawOt['nama_wali'] ?? null),
            'nik_wali' => $rawOt['nik_wali'] ?? null,
            'hubungan_wali' => $rawOt['hubungan_wali'] ?? null,
            'telepon' => $validated['parent_phone'] ?? ($rawOt['telepon'] ?? '-'),
            'email' => $rawOt['email'] ?? 'wali@putraharapan.my.id',
            'alamat' => $validated['parent_address'] ?? ($rawOt['alamat'] ?? '-'),
        ]);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            static fn (StudentStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            StudentStatus::cases()
        );
    }
}
