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
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use App\Support\StudentQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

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

        DB::transaction(function () use ($validated, $unitId, $request): void {
            $student = Student::create([
                'education_unit_id' => $unitId,
                'classroom_id' => $validated['classroom_id'] ?? null,
                'entry_academic_year_id' => $validated['entry_academic_year_id'] ?? null,
                'full_name' => trim($validated['full_name']),
                'nis' => trim($validated['nis']),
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

        $student->load('guardian');

        return Inertia::render('students/form', array_merge(
            $this->formProps($request),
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

        DB::transaction(function () use ($validated, $unitId, $student, $previousStatus, $request): void {
            $student->update([
                'education_unit_id' => $unitId,
                'classroom_id' => $validated['classroom_id'] ?? null,
                'entry_academic_year_id' => $validated['entry_academic_year_id'] ?? null,
                'full_name' => trim($validated['full_name']),
                'nis' => trim($validated['nis']),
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
    private function formProps(Request $request): array
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $classroomsQuery = Classroom::query()
            ->where('is_active', true)
            ->orderBy('name');

        if (! $isFoundationAdmin) {
            $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
        }

        return [
            'student' => null,
            'units' => MasterDataScope::accessibleUnits($user),
            'classrooms' => $classroomsQuery->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']),
            'academicYears' => MasterDataScope::accessibleAcademicYears($user),
            'statuses' => $this->statusOptions(),
            'isFoundationAdmin' => $isFoundationAdmin,
            'defaultUnitId' => $isFoundationAdmin ? null : $user->education_unit_id,
        ];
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
