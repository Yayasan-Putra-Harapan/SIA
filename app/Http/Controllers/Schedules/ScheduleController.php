<?php

namespace App\Http\Controllers\Schedules;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Schedules\SaveClassScheduleRequest;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use App\Services\ScheduleService;
use App\Support\MasterDataScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $scheduleService,
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ClassSchedule::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $units = MasterDataScope::accessibleUnits($user);
        $isLive = $this->mdmRepository->isLiveMode();

        $unitFilter = $isFoundationAdmin
            ? (string) $request->string('education_unit_id', 'all')
            : (string) ($user->education_unit_id ?? '');

        $classroomFilter = (string) $request->string('classroom_id', 'all');
        $dayFilter = (string) $request->string('day_of_week', 'all');
        $teacherFilter = (string) $request->string('teacher_id', 'all');

        if ($isLive) {
            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
            $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));

            $schedules = $this->mdmRepository->schedules()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($c) => $c->where('academic_year_id', $selectedYearId))
                ->when($classroomFilter !== '' && $classroomFilter !== 'all', fn ($c) => $c->where('classroom_id', (int) $classroomFilter))
                ->when($dayFilter !== '' && $dayFilter !== 'all', fn ($c) => $c->where('day_of_week', (int) $dayFilter))
                ->when($teacherFilter !== '' && $teacherFilter !== 'all', fn ($c) => $c->where('teacher_id', (int) $teacherFilter))
                ->sortBy(fn (ClassSchedule $s): string => sprintf('%02d-%s-%06d', (int) $s->day_of_week, (string) $s->start_time, (int) $s->classroom_id))
                ->map(fn (ClassSchedule $s): array => $this->scheduleService->formatItem($s))
                ->values();

            $classrooms = $this->mdmRepository->classrooms()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($c) => $c->where('academic_year_id', $selectedYearId))
                ->sortBy(fn (Classroom $c): string => sprintf('%04d-%s', (int) $c->education_unit_id, (string) $c->name))
                ->values();

            $subjects = $this->mdmRepository->subjects()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->sortBy('name')
                ->values();

            $teachers = $this->mdmRepository->teachers()
                ->where('is_active', true)
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->sortBy('full_name')
                ->values();
        } else {
            $academicYears = AcademicYear::query()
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

            $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
            $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));

            $query = ClassSchedule::query()
                ->with([
                    'educationUnit:id,code,name',
                    'academicYear:id,name',
                    'semester:id,name',
                    'classroom:id,name',
                    'subject:id,code,name',
                    'teacher:id,full_name',
                ])
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                ->when($classroomFilter !== '' && $classroomFilter !== 'all', fn ($q) => $q->where('classroom_id', (int) $classroomFilter))
                ->when($dayFilter !== '' && $dayFilter !== 'all', fn ($q) => $q->where('day_of_week', (int) $dayFilter))
                ->when($teacherFilter !== '' && $teacherFilter !== 'all', fn ($q) => $q->where('teacher_id', (int) $teacherFilter))
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->orderBy('classroom_id');

            $schedules = $query->get()->map(fn (ClassSchedule $s): array => $this->scheduleService->formatItem($s))->values();

            $classrooms = Classroom::query()
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                ->where('is_active', true)
                ->orderBy('education_unit_id')
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']);

            $subjects = Subject::query()
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'code', 'name']);

            $teachers = Teacher::query()
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->where('is_active', true)
                ->orderBy('full_name')
                ->get(['id', 'education_unit_id', 'full_name']);
        }

        return Inertia::render('schedules/index', [
            'schedules' => $schedules,
            'units' => $units,
            'academicYears' => $academicYears,
            'classrooms' => $classrooms,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'days' => collect(ClassSchedule::DAY_LABELS)->map(static fn ($label, $day): array => [
                'value' => (int) $day,
                'label' => $label,
            ])->values(),
            'filters' => [
                'education_unit_id' => $unitFilter,
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'classroom_id' => $classroomFilter,
                'day_of_week' => $dayFilter,
                'teacher_id' => $teacherFilter,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManage' => $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH),
        ]);
    }

    public function store(SaveClassScheduleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $conflict = $this->scheduleService->detectConflict(
            (int) $validated['academic_year_id'],
            (int) $validated['classroom_id'],
            ! empty($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            (int) $validated['day_of_week'],
            (string) $validated['start_time'],
            (string) $validated['end_time']
        );

        if ($conflict !== null) {
            return back()->with('error', $conflict);
        }

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->post('/jadwal-pelajaran', $this->buildMdmSchedulePayload($validated));
            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, $this->mdmScheduleFieldMap(), 'classroom_id');
            }
            $this->mdmRepository->clearCache();

            return back()->with('success', 'Jadwal pelajaran berhasil ditambahkan ke MDM.');
        }

        ClassSchedule::create([
            'education_unit_id' => (int) $validated['education_unit_id'],
            'academic_year_id' => (int) $validated['academic_year_id'],
            'semester_id' => ! empty($validated['semester_id']) ? (int) $validated['semester_id'] : null,
            'classroom_id' => (int) $validated['classroom_id'],
            'subject_id' => (int) $validated['subject_id'],
            'teacher_id' => ! empty($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            'day_of_week' => (int) $validated['day_of_week'],
            'start_time' => $validated['start_time'] . ':00',
            'end_time' => $validated['end_time'] . ':00',
            'room' => $validated['room'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', 'Jadwal pelajaran berhasil ditambahkan.');
    }

    public function update(SaveClassScheduleRequest $request, ClassSchedule $schedule): RedirectResponse
    {
        $validated = $request->validated();

        $conflict = $this->scheduleService->detectConflict(
            (int) $validated['academic_year_id'],
            (int) $validated['classroom_id'],
            ! empty($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            (int) $validated['day_of_week'],
            (string) $validated['start_time'],
            (string) $validated['end_time'],
            $schedule->id
        );

        if ($conflict !== null) {
            return back()->with('error', $conflict);
        }

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->put('/jadwal-pelajaran/' . $schedule->id, $this->buildMdmSchedulePayload($validated));
            if (! ($res['ok'] ?? false)) {
                $this->apiService->throwValidationException($res, $this->mdmScheduleFieldMap(), 'classroom_id');
            }
            $this->mdmRepository->clearCache();

            return back()->with('success', 'Jadwal pelajaran berhasil diperbarui di MDM.');
        }

        $schedule->update([
            'education_unit_id' => (int) $validated['education_unit_id'],
            'academic_year_id' => (int) $validated['academic_year_id'],
            'semester_id' => ! empty($validated['semester_id']) ? (int) $validated['semester_id'] : null,
            'classroom_id' => (int) $validated['classroom_id'],
            'subject_id' => (int) $validated['subject_id'],
            'teacher_id' => ! empty($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            'day_of_week' => (int) $validated['day_of_week'],
            'start_time' => $validated['start_time'] . ':00',
            'end_time' => $validated['end_time'] . ':00',
            'room' => $validated['room'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', 'Jadwal pelajaran berhasil diperbarui.');
    }

    public function destroy(ClassSchedule $schedule): RedirectResponse
    {
        $this->authorize('delete', $schedule);

        if ($this->mdmRepository->isLiveMode()) {
            $res = $this->apiService->delete('/jadwal-pelajaran/' . $schedule->id);
            if (! ($res['ok'] ?? false)) {
                return back()->with('error', $res['server_message'] ?? $res['message'] ?? 'Gagal menghapus jadwal pelajaran di MDM.');
            }
            $this->mdmRepository->clearCache();

            return back()->with('success', 'Jadwal pelajaran berhasil dihapus dari MDM.');
        }

        $schedule->delete();

        return back()->with('success', 'Jadwal pelajaran berhasil dihapus.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildMdmSchedulePayload(array $validated): array
    {
        $dayMap = [1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis', 5 => 'jumat', 6 => 'sabtu'];

        return [
            'kelas_id' => (int) $validated['classroom_id'],
            'mata_pelajaran_id' => (int) $validated['subject_id'],
            'guru_id' => ! empty($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            'hari' => $dayMap[(int) $validated['day_of_week']] ?? 'senin',
            'jam_mulai' => substr((string) $validated['start_time'], 0, 5),
            'jam_selesai' => substr((string) $validated['end_time'], 0, 5),
            'is_aktif' => (bool) ($validated['is_active'] ?? true),
            'keterangan' => $validated['notes'] ?? $validated['room'] ?? null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mdmScheduleFieldMap(): array
    {
        return [
            'kelas_id' => 'classroom_id',
            'mata_pelajaran_id' => 'subject_id',
            'guru_id' => 'teacher_id',
            'hari' => 'day_of_week',
            'jam_mulai' => 'start_time',
            'jam_selesai' => 'end_time',
            'keterangan' => 'notes',
        ];
    }

    public function guruSchedule(Request $request): Response
    {
        $teacher = $request->user()->resolveTeacher();
        if ($teacher !== null && ! $this->mdmRepository->isLiveMode()) {
            $teacher->load([
                'educationUnit:id,code,name,level',
                'assignments.classroom:id,name',
                'assignments.subject:id,code,name',
            ]);
        }

        return Inertia::render('guru/schedule', [
            'teacher' => $teacher,
            'schedules' => $this->scheduleService->forGuru($teacher),
        ]);
    }

    public function siswaSchedule(Request $request): Response
    {
        $student = $request->user()->resolveStudent();
        if ($student !== null && ! $this->mdmRepository->isLiveMode()) {
            $student->load([
                'educationUnit:id,code,name,level',
                'classroom:id,name,academic_year,homeroom_teacher_id',
                'classroom.homeroomTeacher:id,full_name',
            ]);
        }

        return Inertia::render('siswa/schedule', [
            'student' => $student,
            'schedules' => $this->scheduleService->forSiswa($student),
        ]);
    }

    public function downloadAdminPdf(Request $request): HttpResponse
    {
        $this->authorize('viewAny', ClassSchedule::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isLive = $this->mdmRepository->isLiveMode();
        $unitFilter = $isFoundationAdmin
            ? (string) $request->string('education_unit_id', 'all')
            : (string) ($user->education_unit_id ?? '');

        $activeYearId = $isLive
            ? ($this->mdmRepository->activeAcademicYear()?->id ?? 0)
            : (int) (AcademicYear::query()->where('is_active', true)->value('id') ?? 0);

        $selectedYearId = (int) ($request->integer('academic_year_id') ?: $activeYearId);
        $classroomFilter = (string) $request->string('classroom_id', 'all');
        $dayFilter = (string) $request->string('day_of_week', 'all');
        $teacherFilter = (string) $request->string('teacher_id', 'all');

        if ($isLive) {
            $schedules = $this->mdmRepository->schedules()
                ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($c) => $c->where('academic_year_id', $selectedYearId))
                ->when($classroomFilter !== '' && $classroomFilter !== 'all', fn ($c) => $c->where('classroom_id', (int) $classroomFilter))
                ->when($dayFilter !== '' && $dayFilter !== 'all', fn ($c) => $c->where('day_of_week', (int) $dayFilter))
                ->when($teacherFilter !== '' && $teacherFilter !== 'all', fn ($c) => $c->where('teacher_id', (int) $teacherFilter))
                ->sortBy(fn (ClassSchedule $s): string => sprintf('%02d-%s-%06d', (int) $s->day_of_week, (string) $s->start_time, (int) $s->classroom_id))
                ->map(fn (ClassSchedule $s): array => $this->scheduleService->formatItem($s))
                ->values()
                ->all();

            $yearName = $this->mdmRepository->findAcademicYear($selectedYearId)?->name ?? 'Aktif';
            $scopeLabel = $classroomFilter !== 'all'
                ? ($this->mdmRepository->findClassroom((int) $classroomFilter)?->name ?? 'Kelas Terpilih')
                : ($isFoundationAdmin && $unitFilter === 'all' ? 'Seluruh Unit Yayasan' : ($user->educationUnit?->name ?? 'Unit Sekolah'));
        } else {
            $schedules = ClassSchedule::query()
                ->with([
                    'educationUnit:id,code,name',
                    'academicYear:id,name',
                    'semester:id,name',
                    'classroom:id,name',
                    'subject:id,code,name',
                    'teacher:id,full_name',
                ])
                ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                ->when($isFoundationAdmin && $unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                ->when($classroomFilter !== '' && $classroomFilter !== 'all', fn ($q) => $q->where('classroom_id', (int) $classroomFilter))
                ->when($dayFilter !== '' && $dayFilter !== 'all', fn ($q) => $q->where('day_of_week', (int) $dayFilter))
                ->when($teacherFilter !== '' && $teacherFilter !== 'all', fn ($q) => $q->where('teacher_id', (int) $teacherFilter))
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->orderBy('classroom_id')
                ->get()
                ->map(fn (ClassSchedule $s): array => $this->scheduleService->formatItem($s))
                ->values()
                ->all();

            $yearName = AcademicYear::query()->whereKey($selectedYearId)->value('name') ?? 'Aktif';
            $scopeLabel = $classroomFilter !== 'all'
                ? (Classroom::query()->whereKey((int) $classroomFilter)->value('name') ?? 'Kelas Terpilih')
                : ($isFoundationAdmin && $unitFilter === 'all' ? 'Seluruh Unit Yayasan' : ($user->educationUnit?->name ?? 'Unit Sekolah'));
        }

        return $this->renderSchedulePdf(
            $schedules,
            'admin',
            'JADWAL PELAJARAN SEKOLAH (SENIN – SABTU)',
            "Tahun Ajaran {$yearName}",
            $scopeLabel,
            'Jadwal_Pelajaran_Sekolah.pdf'
        );
    }

    public function downloadGuruPdf(Request $request): HttpResponse
    {
        $teacher = $request->user()->resolveTeacher();
        if ($teacher !== null && ! $this->mdmRepository->isLiveMode()) {
            $teacher->load('educationUnit:id,code,name');
        }
        $schedules = $this->scheduleService->forGuru($teacher);

        return $this->renderSchedulePdf(
            $schedules,
            'guru',
            'JADWAL MENGAJAR GURU (SENIN – SABTU)',
            $teacher?->educationUnit?->name ?? 'Yayasan Pendidikan Putra Harapan',
            ($teacher?->full_name ?? $request->user()->name) . ($teacher?->nip ? " (NIP. {$teacher->nip})" : ''),
            'Jadwal_Mengajar_' . Str::slug($teacher?->full_name ?? $request->user()->name) . '.pdf'
        );
    }

    public function downloadSiswaPdf(Request $request): HttpResponse
    {
        $student = $request->user()->resolveStudent();
        if ($student !== null && ! $this->mdmRepository->isLiveMode()) {
            $student->load(['educationUnit:id,code,name', 'classroom:id,name,academic_year']);
        }
        $schedules = $this->scheduleService->forSiswa($student);

        return $this->renderSchedulePdf(
            $schedules,
            'siswa',
            'JADWAL PELAJARAN SISWA (SENIN – SABTU)',
            $student?->educationUnit?->name ?? 'Yayasan Pendidikan Putra Harapan',
            sprintf('%s • Kelas %s', $student?->full_name ?? $request->user()->name, $student?->classroom?->name ?? '-'),
            'Jadwal_Pelajaran_' . Str::slug($student?->classroom?->name ?? $request->user()->name) . '.pdf'
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $schedules
     */
    private function renderSchedulePdf(
        array $schedules,
        string $mode,
        string $title,
        string $subtitle,
        string $scopeLabel,
        string $filename
    ): HttpResponse {
        $logoDataUri = null;
        $logoFullPath = public_path('images/logo.png');
        if (is_file($logoFullPath)) {
            $logoDataUri = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoFullPath));
        }

        $pdf = Pdf::loadView('pdf.schedule', [
            'schedules' => $schedules,
            'days' => ClassSchedule::DAY_LABELS,
            'mode' => $mode,
            'title' => $title,
            'subtitle' => $subtitle,
            'scopeLabel' => $scopeLabel,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }
}
