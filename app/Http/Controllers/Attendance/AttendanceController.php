<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\SaveBulkAttendanceRequest;
use App\Http\Requests\Attendance\UpdateSingleAttendanceRequest;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceHistory;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Student;
use App\Services\AcademicAttendanceService;
use App\Services\MasterData\MdmRepository;
use App\Support\AttendanceQueryBuilder;
use App\Support\MasterDataScope;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AcademicAttendanceService $attendanceService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Attendance::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $classrooms = $this->mdmRepository->classrooms();
            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classrooms = $classrooms->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->assignedClassroomIds();
                $classrooms = $classrooms->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            }
            $classrooms = $classrooms->sortBy('name')->values();
        } else {
            $classroomsQuery = Classroom::query()
                ->with('educationUnit:id,code,name')
                ->orderBy('name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
                $classroomsQuery->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            }

            $classrooms = $classroomsQuery->get(['id', 'education_unit_id', 'name', 'academic_year']);
        }

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);
        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $activeSemester = $activeYear?->semesters->firstWhere('is_active', true) ?? $activeYear?->semesters->first();

        $effectiveRequest = clone $request;
        $yearParam = $request->has('academic_year_id')
            ? (string) $request->string('academic_year_id')
            : ($activeYear ? (string) $activeYear->id : 'all');
        $semesterParam = $request->has('semester_id')
            ? (string) $request->string('semester_id')
            : ($activeSemester ? (string) $activeSemester->id : 'all');

        $effectiveRequest->merge([
            'academic_year_id' => $yearParam,
            'semester_id' => $semesterParam,
        ]);

        $allAttendances = AttendanceQueryBuilder::build($effectiveRequest)->get();
        $studentGroups = $allAttendances
            ->groupBy('student_id')
            ->map(function ($rows): array {
                /** @var Attendance $first */
                $first = $rows->first();
                $hadir = $rows->where('status', AttendanceStatus::HADIR->value)->count();
                $sakit = $rows->where('status', AttendanceStatus::SAKIT->value)->count();
                $izin = $rows->where('status', AttendanceStatus::IZIN->value)->count();
                $alpa = $rows->where('status', AttendanceStatus::ALPA->value)->count();
                $total = $rows->count();

                return [
                    'student_id' => $first->student_id,
                    'student_name' => $first->student?->full_name ?? '-',
                    'nis' => $first->student?->nis ?? '-',
                    'unit_code' => $first->educationUnit?->code ?? '-',
                    'classroom_name' => $first->classroom?->name ?? '-',
                    'hadir' => $hadir,
                    'sakit' => $sakit,
                    'izin' => $izin,
                    'alpa' => $alpa,
                    'total' => $total,
                    'percentage' => $total > 0 ? round(($hadir / $total) * 100, 1) : 0.0,
                    'items' => $rows->sortByDesc('attendance_date')->take(30)->values()->map(fn (Attendance $a): array => [
                        'id' => $a->id,
                        'attendance_date' => $a->attendance_date?->format('Y-m-d') ?? '-',
                        'status' => $a->status,
                        'notes' => $a->notes,
                    ])->all(),
                ];
            })
            ->sortBy('student_name')
            ->values();

        return Inertia::render('attendance/index', [
            'attendances' => AttendanceQueryBuilder::build($effectiveRequest)->paginate(15)->withQueryString(),
            'studentGroups' => $studentGroups,
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'statusOptions' => $this->statusOptions(),
            'filters' => [
                'search' => (string) $request->string('search'),
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'classroom_id' => (string) $request->string('classroom_id'),
                'academic_year_id' => $yearParam,
                'semester_id' => $semesterParam,
                'status' => (string) $request->string('status'),
                'date_from' => (string) $request->string('date_from'),
                'date_to' => (string) $request->string('date_to'),
                'sort_by' => (string) $request->string('sort_by', 'attendance_date'),
                'sort_dir' => (string) $request->string('sort_dir', 'desc'),
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManageHolidays' => $user->can('manageHolidays', Attendance::class),
        ]);
    }

    public function input(Request $request): Response
    {
        $this->authorize('viewAny', Attendance::class);

        $user = $request->user();
        $isGuru = $user->hasRole(UserRole::GURU);
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isLive = $this->mdmRepository->isLiveMode();

        $academicYears = $this->scopedAcademicYears($user, $isFoundationAdmin);

        if ($isLive) {
            $classrooms = $this->mdmRepository->classrooms()->where('is_active', true);
            if ($isGuru) {
                $assignedClassroomIds = $user->assignedClassroomIds();
                $classrooms = $classrooms->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            } elseif (! $isFoundationAdmin) {
                $classrooms = $classrooms->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            }
            $classrooms = $classrooms->sortBy('name')->values();
        } elseif ($isGuru) {
            $assignedClassroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
            $classrooms = Classroom::query()
                ->with('educationUnit:id,code,name')
                ->where('is_active', true)
                ->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0])
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']);
        } else {
            $classrooms = Classroom::query()
                ->with('educationUnit:id,code,name')
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']);
        }

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));
        $selectedClassroomId = (int) $request->integer('classroom_id');

        $rawDate = trim((string) $request->string('attendance_date'));
        $selectedDate = $rawDate !== '' ? Carbon::parse($rawDate)->toDateString() : now()->toDateString();

        $roster = [];
        $holiday = null;
        $selectedClassroom = null;
        $existingSession = null;

        if ($selectedYearId > 0 && $selectedSemesterId > 0 && $selectedClassroomId > 0) {
            if (! $user->can('manageForClassroom', [Attendance::class, $selectedClassroomId])) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengelola absensi kelas ini.');
            }

            $selectedClassroom = $isLive
                ? ($this->mdmRepository->findClassroom($selectedClassroomId) ?? abort(404))
                : Classroom::with('educationUnit:id,code,name')->findOrFail($selectedClassroomId);
            $holiday = $this->attendanceService->findHoliday($selectedClassroom->education_unit_id, $selectedDate);

            $existingSession = AttendanceSession::query()
                ->where('classroom_id', $selectedClassroomId)
                ->whereDate('attendance_date', $selectedDate)
                ->where('session_type', 'harian')
                ->first(['id', 'notes', 'updated_at']);

            $existingAttendances = Attendance::query()
                ->with('recordedByUser:id,name')
                ->where('classroom_id', $selectedClassroomId)
                ->whereDate('attendance_date', $selectedDate)
                ->where('session_type', 'harian')
                ->get()
                ->keyBy('student_id');

            $students = $isLive
                ? $this->mdmRepository->students()
                    ->where('classroom_id', $selectedClassroomId)
                    ->where('status', StudentStatus::AKTIF->value)
                    ->sortBy('full_name')
                    ->values()
                : Student::query()
                    ->where('classroom_id', $selectedClassroomId)
                    ->where('status', StudentStatus::AKTIF->value)
                    ->orderBy('full_name')
                    ->get(['id', 'nis', 'nisn', 'full_name', 'gender', 'status']);

            $roster = $students->map(function (Student $student) use ($existingAttendances): array {
                /** @var Attendance|null $record */
                $record = $existingAttendances->get($student->id);

                // Jangan otomatis isi Hadir jika belum tercatat; kosongkan agar guru sadar mengisi
                return [
                    'student_id' => $student->id,
                    'nis' => $student->nis,
                    'full_name' => $student->full_name,
                    'gender' => $student->gender,
                    'existing_attendance_id' => $record?->id,
                    'status' => $record?->status ?? '',
                    'notes' => $record?->notes ?? '',
                    'recorded_by_name' => $record?->recordedByUser?->name,
                ];
            })->values();
        }

        return Inertia::render('attendance/input', [
            'academicYears' => $academicYears,
            'classrooms' => $classrooms,
            'selectedClassroom' => $selectedClassroom,
            'selection' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'classroom_id' => $selectedClassroomId ?: null,
                'attendance_date' => $selectedDate,
            ],
            'holiday' => $holiday,
            'existingSession' => $existingSession,
            'roster' => $roster,
            'statusOptions' => $this->statusOptions(),
        ]);
    }

    public function saveBulk(SaveBulkAttendanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $classroom = $this->mdmRepository->isLiveMode()
            ? ($this->mdmRepository->findClassroom((int) $validated['classroom_id']) ?? abort(404))
            : Classroom::query()->findOrFail((int) $validated['classroom_id']);
        $academicYearId = (int) $validated['academic_year_id'];
        $semesterId = (int) $validated['semester_id'];
        $attendanceDate = Carbon::parse((string) $validated['attendance_date'])->toDateString();
        $sessionType = (string) ($validated['session_type'] ?? 'harian');
        $teacherId = $user->resolveTeacher()?->id;

        DB::transaction(function () use (
            $validated,
            $classroom,
            $academicYearId,
            $semesterId,
            $attendanceDate,
            $sessionType,
            $teacherId,
            $user
        ): void {
            $session = AttendanceSession::query()
                ->where('classroom_id', $classroom->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->where('session_type', $sessionType)
                ->first();

            if ($session !== null) {
                $session->update([
                    'academic_year_id' => $academicYearId,
                    'semester_id' => $semesterId,
                    'teacher_id' => $teacherId ?? $session->teacher_id,
                    'notes' => $validated['session_notes'] ?? $session->notes,
                    'updated_by' => $user->id,
                ]);
            } else {
                $session = AttendanceSession::create([
                    'education_unit_id' => $classroom->education_unit_id,
                    'classroom_id' => $classroom->id,
                    'academic_year_id' => $academicYearId,
                    'semester_id' => $semesterId,
                    'teacher_id' => $teacherId,
                    'attendance_date' => $attendanceDate,
                    'session_type' => $sessionType,
                    'notes' => $validated['session_notes'] ?? null,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }

            foreach ($validated['records'] as $entry) {
                $studentId = (int) $entry['student_id'];
                $newStatus = (string) $entry['status'];
                $newNotes = isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                    ? trim((string) $entry['notes'])
                    : null;

                $existing = Attendance::query()
                    ->where('student_id', $studentId)
                    ->whereDate('attendance_date', $attendanceDate)
                    ->where('session_type', $sessionType)
                    ->first();

                if ($existing !== null) {
                    $previousStatus = $existing->status;
                    $previousNotes = $existing->notes;

                    $existing->update([
                        'attendance_session_id' => $session->id,
                        'education_unit_id' => $classroom->education_unit_id,
                        'classroom_id' => $classroom->id,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'teacher_id' => $teacherId ?? $existing->teacher_id,
                        'status' => $newStatus,
                        'notes' => $newNotes,
                        'updated_by' => $user->id,
                    ]);

                    if ($previousStatus !== $newStatus || $previousNotes !== $newNotes) {
                        AttendanceHistory::create([
                            'attendance_id' => $existing->id,
                            'student_id' => $existing->student_id,
                            'previous_status' => $previousStatus,
                            'new_status' => $newStatus,
                            'previous_notes' => $previousNotes,
                            'new_notes' => $newNotes,
                            'changed_by' => $user->id,
                            'reason' => $validated['reason'] ?? 'Pembaruan absensi kelas',
                            'created_at' => now(),
                        ]);
                    }
                } else {
                    $attendance = Attendance::create([
                        'attendance_session_id' => $session->id,
                        'student_id' => $studentId,
                        'education_unit_id' => $classroom->education_unit_id,
                        'classroom_id' => $classroom->id,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'teacher_id' => $teacherId,
                        'attendance_date' => $attendanceDate,
                        'session_type' => $sessionType,
                        'status' => $newStatus,
                        'notes' => $newNotes,
                        'recorded_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);

                    AttendanceHistory::create([
                        'attendance_id' => $attendance->id,
                        'student_id' => $attendance->student_id,
                        'previous_status' => null,
                        'new_status' => $newStatus,
                        'previous_notes' => null,
                        'new_notes' => $newNotes,
                        'changed_by' => $user->id,
                        'reason' => $validated['reason'] ?? 'Pencatatan awal absensi kelas',
                        'created_at' => now(),
                    ]);
                }
            }
        });

        return back()->with('success', count($validated['records']).' catatan absensi siswa berhasil disimpan.');
    }

    public function show(Request $request, Attendance $attendance): Response
    {
        $this->authorize('view', $attendance);

        $attendance->load([
            'student:id,nis,nisn,full_name,status',
            'educationUnit:id,code,name',
            'classroom:id,name,academic_year',
            'academicYear:id,name',
            'semester:id,type,name',
            'teacher:id,full_name',
            'recordedByUser:id,name',
            'histories.changedByUser:id,name',
        ]);

        return Inertia::render('attendance/show', [
            'attendance' => $attendance,
            'statusOptions' => $this->statusOptions(),
            'canEdit' => $request->user()->can('update', $attendance),
        ]);
    }

    public function update(UpdateSingleAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        $validated = $request->validated();
        $newStatus = (string) $validated['status'];
        $newNotes = array_key_exists('notes', $validated)
            ? (trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null)
            : $attendance->notes;

        $previousStatus = $attendance->status;
        $previousNotes = $attendance->notes;

        DB::transaction(function () use (
            $attendance,
            $newStatus,
            $newNotes,
            $previousStatus,
            $previousNotes,
            $validated,
            $request
        ): void {
            $attendance->update([
                'status' => $newStatus,
                'notes' => $newNotes,
                'updated_by' => $request->user()->id,
            ]);

            if ($previousStatus !== $newStatus || $previousNotes !== $newNotes) {
                AttendanceHistory::create([
                    'attendance_id' => $attendance->id,
                    'student_id' => $attendance->student_id,
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus,
                    'previous_notes' => $previousNotes,
                    'new_notes' => $newNotes,
                    'changed_by' => $request->user()->id,
                    'reason' => $validated['reason'] ?? 'Perubahan status kehadiran individu',
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Data kehadiran siswa berhasil diperbarui.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Attendance::class);

        $records = AttendanceQueryBuilder::build($request)->get();

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Tanggal',
                'NIS',
                'Nama Siswa',
                'Unit Pendidikan',
                'Kelas',
                'Tahun Ajaran',
                'Semester',
                'Status Kehadiran',
                'Catatan',
                'Dicatat Oleh',
            ]);

            foreach ($records as $record) {
                fputcsv($handle, [
                    $record->attendance_date?->format('Y-m-d'),
                    $record->student?->nis,
                    $record->student?->full_name,
                    $record->educationUnit?->code,
                    $record->classroom?->name,
                    $record->academicYear?->name,
                    $record->semester?->name,
                    $record->statusLabel(),
                    $record->notes,
                    $record->recordedByUser?->name,
                ]);
            }

            fclose($handle);
        }, 'daftar-absensi-siswa.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, AcademicYear>
     */
    private function scopedAcademicYears($user, bool $isFoundationAdmin)
    {
        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();
        }

        return AcademicYear::query()
            ->with('semesters:id,academic_year_id,type,name,is_active')
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where(function ($sub) use ($user): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $user->education_unit_id ?? 0);
                })
            )
            ->orderByDesc('is_active')
            ->orderByDesc('name')
            ->get(['id', 'education_unit_id', 'name', 'is_active']);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            static fn (AttendanceStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            AttendanceStatus::cases()
        );
    }
}
