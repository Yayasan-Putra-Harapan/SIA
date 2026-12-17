<?php

namespace App\Http\Controllers\Siswa;

use App\Enums\ReportCardStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\StudentSelfUpdateRequest;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Extracurricular;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Models\StudentProfileChangeRequest;
use App\Services\AcademicAttendanceService;
use App\Services\AcademicGradeService;
use App\Services\DashboardSummaryService;
use App\Services\MasterData\MdmRepository;
use App\Services\ReportCardService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AcademicGradeService $gradeService,
        private readonly AcademicAttendanceService $attendanceService,
        private readonly DashboardSummaryService $summaryService,
        private readonly ReportCardService $reportCardService,
        private readonly ScheduleService $scheduleService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $student = $this->resolveCurrentStudent($request);

        return Inertia::render('dashboards/siswa', [
            'student' => $student,
            'photoUrl' => $this->resolvePhotoUrl($student),
            'profileChangeRequests' => $student?->profileChangeRequests?->take(8)->values() ?? [],
            'academicSummary' => $this->summaryService->forSiswa($student),
            'weeklySchedule' => $this->scheduleService->forSiswa($student),
        ]);
    }

    public function showProfile(Request $request, ?Student $student = null): Response
    {
        $target = $student ?? $this->resolveCurrentStudent($request);

        if ($target === null) {
            abort(403, 'Profil data siswa tidak ditemukan.');
        }

        $this->authorize('view', $target);

        if ($student !== null) {
            $target->load('profileChangeRequests');
            if (! $this->mdmRepository->isLiveMode()) {
                $target->load([
                    'user:id,name,username,email',
                    'educationUnit',
                    'classroom',
                    'entryAcademicYear',
                    'guardian',
                ]);
            }
        }

        return Inertia::render('dashboards/siswa', [
            'student' => $target,
            'photoUrl' => $this->resolvePhotoUrl($target),
            'profileChangeRequests' => $target->profileChangeRequests->take(8)->values(),
        ]);
    }

    public function updateOwnProfile(StudentSelfUpdateRequest $request): RedirectResponse
    {
        $student = $this->resolveCurrentStudent($request);

        if ($student === null) {
            abort(403, 'Profil data siswa tidak ditemukan.');
        }

        $validated = $request->validated();
        $photoPath = $this->findLocalPhotoPath((int) $student->id) ?? $student->photo_path;

        if ($request->hasFile('photo')) {
            $this->deleteLocalPhotos((int) $student->id, $student->photo_path);
            $extension = strtolower($request->file('photo')->getClientOriginalExtension() ?: 'jpg');
            $photoPath = $request->file('photo')->storeAs(
                'student-photos',
                'student_' . $student->id . '.' . $extension,
                'local',
            );
        }

        if ($this->mdmRepository->isLiveMode()) {
            $overridePath = $this->localProfileOverridePath((int) $student->id);
            Storage::disk('local')->put($overridePath, json_encode([
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'photo_path' => $photoPath,
            ], JSON_UNESCAPED_UNICODE));

            return back()->with('success', 'Foto profil dan kontak pribadi Anda berhasil diperbarui.');
        }

        $student->update([
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'photo_path' => $photoPath,
        ]);

        return back()->with('success', 'Profil dan kontak pribadi Anda berhasil diperbarui.');
    }

    public function photo(Request $request, Student|int|string $student): BinaryFileResponse
    {
        $studentId = $student instanceof Student ? (int) $student->id : (int) $student;
        $user = $request->user();

        if ($user !== null && $user->hasRole(UserRole::SISWA)) {
            $ownStudent = $user->resolveStudent();
            if ($ownStudent === null || (int) $ownStudent->id !== $studentId) {
                abort(403, 'Anda tidak berhak melihat foto siswa ini.');
            }
            $model = $ownStudent;
        } else {
            $model = Student::query()->find($studentId) ?? $this->mdmRepository->findStudent($studentId);
            if ($model === null) {
                abort(404, 'Data siswa tidak ditemukan.');
            }
            $this->authorize('view', $model);
        }

        $photoPath = $this->findLocalPhotoPath($studentId, $model->photo_path);
        if ($photoPath === null || ! Storage::disk('local')->exists($photoPath)) {
            abort(404, 'Foto siswa tidak ditemukan.');
        }

        return response()->file(Storage::disk('local')->path($photoPath));
    }

    public function requestProfileFix(Request $request): RedirectResponse
    {
        $student = $this->resolveCurrentStudent($request);

        if ($student === null) {
            abort(403, 'Profil data siswa tidak ditemukan.');
        }

        $validated = $request->validate([
            'field_name' => ['required', 'string', Rule::in([
                'full_name',
                'nis',
                'nisn',
                'birth_place',
                'birth_date',
                'gender',
                'classroom_name',
                'guardian_name',
            ])],
            'requested_value' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        StudentProfileChangeRequest::create([
            'student_id' => $student->id,
            'education_unit_id' => $student->education_unit_id,
            'field_name' => $validated['field_name'],
            'requested_value' => $validated['requested_value'],
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Pengajuan perbaikan data siswa telah dikirim ke pihak sekolah.');
    }

    public function grades(Request $request): Response
    {
        $student = $this->resolveCurrentStudent($request);
        $academicYears = $this->resolveAcademicYearsForStudent($student);

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $summary = null;
        $historicalGrades = collect();

        if ($student !== null) {
            if ($selectedYearId > 0 && $selectedSemesterId > 0) {
                $summary = $this->gradeService->calculateStudentSemesterSummary($student, $selectedYearId, $selectedSemesterId);
            }

            $historicalGrades = Grade::query()
                ->with(['subject:id,code,name', 'classroom:id,name,academic_year', 'academicYear:id,name', 'semester:id,type,name'])
                ->where('student_id', $student->id)
                ->orderByDesc('academic_year_id')
                ->orderByDesc('semester_id')
                ->orderBy('subject_id')
                ->get();
        }

        $gradeGroups = $historicalGrades
            ->groupBy(fn (Grade $grade): string => implode('-', [
                (int) $grade->academic_year_id,
                (int) $grade->classroom_id,
                (int) $grade->semester_id,
            ]))
            ->map(function (Collection $items, string $groupKey) use ($student): array {
                /** @var Grade $first */
                $first = $items->first();
                $scored = $items->filter(fn (Grade $g): bool => $g->final_score !== null);

                return [
                    'group_key' => $groupKey,
                    'academic_year_id' => (int) $first->academic_year_id,
                    'academic_year_name' => $first->academicYear?->name
                        ?? $first->classroom?->academic_year
                        ?? ('Tahun Ajaran #' . $first->academic_year_id),
                    'classroom_id' => (int) $first->classroom_id,
                    'classroom_name' => $first->classroom?->name
                        ?? $student?->classroom?->name
                        ?? ('Kelas #' . $first->classroom_id),
                    'semester_id' => (int) $first->semester_id,
                    'semester_name' => $first->semester?->name
                        ?? ('Semester ' . ucfirst((string) ($first->semester?->type ?? $first->semester_id))),
                    'semester_type' => $first->semester?->type ?? null,
                    'subject_count' => $items->count(),
                    'graded_count' => $scored->count(),
                    'passed_count' => $scored->filter(fn (Grade $g): bool => (bool) $g->is_passed)->count(),
                    'below_kkm_count' => $scored->filter(fn (Grade $g): bool => ! (bool) $g->is_passed)->count(),
                    'average_score' => $scored->isNotEmpty() ? round((float) $scored->avg('final_score'), 2) : null,
                    'grades' => $items->map(fn (Grade $g): array => [
                        'id' => $g->id,
                        'subject_code' => $g->subject?->code ?? '-',
                        'subject_name' => $g->subject?->name ?? ('Mata Pelajaran #' . $g->subject_id),
                        'final_score' => $g->final_score !== null ? (float) $g->final_score : null,
                        'kkm_snapshot' => (float) $g->kkm_snapshot,
                        'is_passed' => (bool) $g->is_passed,
                        'notes' => $g->notes,
                    ])->values()->all(),
                ];
            })
            ->sortByDesc(fn (array $group): string => sprintf('%06d-%06d-%06d', $group['academic_year_id'], $group['semester_id'], $group['classroom_id']))
            ->values()
            ->all();

        return Inertia::render('siswa/grades', [
            'student' => $student,
            'academicYears' => $academicYears,
            'selection' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
            ],
            'summary' => $summary,
            'historicalGrades' => $historicalGrades,
            'gradeGroups' => $gradeGroups,
        ]);
    }

    public function attendance(Request $request): Response
    {
        $student = $this->resolveCurrentStudent($request);
        $academicYears = $this->resolveAcademicYearsForStudent($student);

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $allowedPeriods = ['harian', 'mingguan', 'bulanan', 'semester', 'tahun_ajaran'];
        $periodType = (string) $request->string('period_type', 'semester');
        if (! in_array($periodType, $allowedPeriods, true)) {
            $periodType = 'semester';
        }

        $selectedDate = trim((string) $request->string('date')) ?: now()->toDateString();
        $selectedMonth = trim((string) $request->string('month')) ?: now()->format('Y-m');

        $summary = null;
        $records = collect();

        if ($student !== null) {
            $periodParams = [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'date' => $selectedDate,
                'month' => $selectedMonth,
            ];

            $summary = $this->attendanceService->calculateStudentSummary($student, $periodType, $periodParams);

            $recordsQuery = Attendance::query()
                ->with([
                    'classroom:id,name,academic_year',
                    'academicYear:id,name',
                    'semester:id,type,name',
                    'recordedByUser:id,name',
                ])
                ->where('student_id', $student->id);

            $this->attendanceService->applyPeriodFilter($recordsQuery, $periodType, $periodParams);

            $records = $recordsQuery
                ->orderByDesc('attendance_date')
                ->orderByDesc('id')
                ->get();
        }

        $monthlySummaries = $records
            ->groupBy(fn (Attendance $record): string => $record->attendance_date->format('Y-m'))
            ->map(function (Collection $items, string $monthKey): array {
                $distinct = $items->keyBy(fn (Attendance $record): string => $record->attendance_date->format('Y-m-d'));
                $hadirCount = $distinct->where('status', 'hadir')->count();
                $sakitCount = $distinct->where('status', 'sakit')->count();
                $izinCount = $distinct->where('status', 'izin')->count();
                $alpaCount = $distinct->where('status', 'alpa')->count();
                $absentCount = $sakitCount + $izinCount + $alpaCount;
                $validDaysCount = $distinct->count();
                $percentage = $validDaysCount > 0 ? round(($hadirCount / $validDaysCount) * 100, 1) : null;

                return [
                    'month_key' => $monthKey,
                    'month_label' => Carbon::createFromFormat('Y-m', $monthKey)->locale('id')->translatedFormat('F Y'),
                    'hadir_count' => $hadirCount,
                    'sakit_count' => $sakitCount,
                    'izin_count' => $izinCount,
                    'alpa_count' => $alpaCount,
                    'absent_count' => $absentCount,
                    'valid_days_count' => $validDaysCount,
                    'attendance_percentage' => $percentage,
                    'records' => $items->map(fn (Attendance $row): array => [
                        'id' => $row->id,
                        'attendance_date' => $row->attendance_date->format('Y-m-d'),
                        'status' => $row->status,
                        'notes' => $row->notes,
                        'classroom_name' => $row->classroom?->name ?? '-',
                        'recorded_by_name' => $row->recordedByUser?->name ?? 'Sistem',
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('month_key')
            ->values()
            ->all();

        return Inertia::render('siswa/attendance', [
            'student' => $student,
            'academicYears' => $academicYears,
            'selection' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'period_type' => $periodType,
                'date' => $selectedDate,
                'month' => $selectedMonth,
            ],
            'summary' => $summary,
            'records' => $records,
            'monthlySummaries' => $monthlySummaries,
        ]);
    }

    public function reportCard(Request $request): Response
    {
        $student = $this->resolveCurrentStudent($request);
        $academicYears = $this->resolveAcademicYearsForStudent($student);

        $publishedCards = $student !== null
            ? ReportCard::query()
                ->with(['academicYear:id,name', 'semester:id,type,name', 'publishedByUser:id,name'])
                ->where('student_id', $student->id)
                ->where('status', ReportCardStatus::DITERBITKAN->value)
                ->orderByDesc('academic_year_id')
                ->orderByDesc('semester_id')
                ->get()
            : collect();

        $latestPublished = $publishedCards->first();

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($latestPublished?->academic_year_id ?? $activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($latestPublished && $latestPublished->academic_year_id === $selectedYearId ? $latestPublished->semester_id : ($activeSemester?->id ?? 0)));
        $selectedSemester = $selectedYear?->semesters->firstWhere('id', $selectedSemesterId);

        $document = null;
        $publishedCard = null;

        if ($student !== null && $selectedYear !== null && $selectedSemester !== null) {
            $publishedCard = $publishedCards->first(
                static fn (ReportCard $rc): bool => $rc->academic_year_id === $selectedYear->id && $rc->semester_id === $selectedSemester->id
            );

            if ($publishedCard !== null) {
                $document = $this->reportCardService->resolveDocumentPayload(
                    $student,
                    $selectedYear,
                    $selectedSemester,
                    $publishedCard
                );
            }
        }

        return Inertia::render('siswa/report-card', [
            'student' => $student,
            'academicYears' => $academicYears,
            'publishedPeriods' => $publishedCards->map(static fn (ReportCard $rc): array => [
                'id' => $rc->id,
                'academic_year_id' => $rc->academic_year_id,
                'academic_year_name' => $rc->academicYear?->name,
                'semester_id' => $rc->semester_id,
                'semester_name' => $rc->semester?->name,
                'version' => $rc->version,
                'published_at' => $rc->published_at?->translatedFormat('d M Y H:i'),
                'is_test_data' => $rc->is_test_data,
            ])->values(),
            'selection' => [
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'semester_id' => $selectedSemesterId ? (string) $selectedSemesterId : '',
            ],
            'document' => $document,
            'isPublished' => $publishedCard !== null,
        ]);
    }

    public function extracurriculars(Request $request): Response
    {
        $student = $this->resolveCurrentStudent($request);
        $academicYears = $this->resolveAcademicYearsForStudent($student);

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        if ($student !== null) {
            $catalog = $this->mdmRepository->isLiveMode()
                ? $this->mdmRepository->extracurriculars()
                    ->filter(fn (Extracurricular $e): bool => (int) $e->education_unit_id === (int) $student->education_unit_id && (bool) $e->is_active)
                    ->sortBy('name')
                    ->values()
                : Extracurricular::query()
                    ->where('education_unit_id', $student->education_unit_id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'coach_name', 'description']);
        } else {
            $catalog = collect();
        }

        $myRecords = ($student !== null && $selectedYearId > 0 && $selectedSemesterId > 0)
            ? StudentExtracurricular::query()
                ->with(['extracurricular:id,name,coach_name,description', 'reviewedByUser:id,name'])
                ->where('student_id', $student->id)
                ->where('academic_year_id', $selectedYearId)
                ->where('semester_id', $selectedSemesterId)
                ->orderByDesc('id')
                ->get()
            : collect();

        return Inertia::render('siswa/extracurriculars', [
            'student' => $student,
            'academicYears' => $academicYears,
            'selection' => [
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'semester_id' => $selectedSemesterId ? (string) $selectedSemesterId : '',
            ],
            'catalog' => $catalog,
            'records' => $myRecords,
        ]);
    }

    public function applyExtracurricular(Request $request): RedirectResponse
    {
        $student = $this->resolveCurrentStudent($request);

        if ($student === null) {
            abort(403, 'Profil data siswa tidak ditemukan.');
        }

        $validated = $request->validate([
            'extracurricular_id' => ['required', 'integer', 'exists:extracurriculars,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'participation_note' => ['nullable', 'string', 'max:120'],
        ]);

        if ($this->mdmRepository->isLiveMode()) {
            $extracurricular = $this->mdmRepository->findExtracurricular((int) $validated['extracurricular_id']);
            if ($extracurricular === null || (int) $extracurricular->education_unit_id !== (int) $student->education_unit_id || ! $extracurricular->is_active) {
                abort(404);
            }
            $semester = $this->mdmRepository->findSemester((int) $validated['semester_id']);
            if ($semester === null || (int) $semester->academic_year_id !== (int) $validated['academic_year_id']) {
                abort(404);
            }
        } else {
            $extracurricular = Extracurricular::query()
                ->where('education_unit_id', $student->education_unit_id)
                ->where('is_active', true)
                ->findOrFail((int) $validated['extracurricular_id']);

            Semester::query()
                ->where('academic_year_id', (int) $validated['academic_year_id'])
                ->findOrFail((int) $validated['semester_id']);
        }

        $existing = StudentExtracurricular::query()
            ->where('student_id', $student->id)
            ->where('extracurricular_id', $extracurricular->id)
            ->where('academic_year_id', (int) $validated['academic_year_id'])
            ->where('semester_id', (int) $validated['semester_id'])
            ->first();

        if ($existing !== null && $existing->status === 'approved') {
            return back()->with('error', 'Anda sudah terdaftar dan disetujui pada ekstrakurikuler ini.');
        }

        StudentExtracurricular::updateOrCreate(
            [
                'student_id' => $student->id,
                'extracurricular_id' => $extracurricular->id,
                'academic_year_id' => (int) $validated['academic_year_id'],
                'semester_id' => (int) $validated['semester_id'],
            ],
            [
                'education_unit_id' => $student->education_unit_id,
                'participation_note' => $validated['participation_note'] ?? 'Mengajukan pendaftaran peserta',
                'status' => 'pending',
                'rejection_reason' => null,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        return back()->with('success', 'Pendaftaran ekstrakurikuler dikirim (Menunggu ACC guru/pembina).');
    }

    public function cancelExtracurricular(Request $request, StudentExtracurricular $studentExtracurricular): RedirectResponse
    {
        $student = $this->resolveCurrentStudent($request);

        if ($student === null || (int) $studentExtracurricular->student_id !== (int) $student->id) {
            abort(403, 'Anda tidak berhak membatalkan pendaftaran ekstrakurikuler ini.');
        }

        if ($studentExtracurricular->status !== 'pending') {
            return back()->with('error', 'Hanya pendaftaran berstatus Menunggu ACC yang dapat dibatalkan.');
        }

        $studentExtracurricular->delete();

        return back()->with('success', 'Pendaftaran ekstrakurikuler berhasil dibatalkan.');
    }

    private function resolveCurrentStudent(Request $request): ?Student
    {
        $student = $request->user()->resolveStudent();
        if ($student === null) {
            return null;
        }

        $student->load('profileChangeRequests');
        if (! $this->mdmRepository->isLiveMode()) {
            $student->load([
                'educationUnit',
                'classroom.homeroomTeacher',
                'entryAcademicYear',
                'guardian',
            ]);
        } else {
            $override = $this->readLocalProfileOverride((int) $student->id);
            if ($override !== []) {
                if (array_key_exists('phone', $override) && $override['phone'] !== null) {
                    $student->phone = $override['phone'];
                }
                if (array_key_exists('address', $override) && $override['address'] !== null) {
                    $student->address = $override['address'];
                }
                if (! empty($override['photo_path'])) {
                    $student->photo_path = $override['photo_path'];
                }
            }
            if (blank($student->photo_path)) {
                $localPhoto = $this->findLocalPhotoPath((int) $student->id);
                if ($localPhoto !== null) {
                    $student->photo_path = $localPhoto;
                }
            }
        }

        return $student;
    }

    /**
     * @return Collection<int, AcademicYear>
     */
    private function resolveAcademicYearsForStudent(?Student $student): Collection
    {
        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->academicYears()
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();
        }

        return AcademicYear::query()
            ->with('semesters:id,academic_year_id,type,name,is_active,end_date')
            ->when(
                $student !== null,
                fn ($q) => $q->where(function ($sub) use ($student): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $student->education_unit_id);
                })
            )
            ->orderByDesc('is_active')
            ->orderByDesc('name')
            ->get(['id', 'education_unit_id', 'name', 'is_active']);
    }

    private function resolvePhotoUrl(?Student $student): ?string
    {
        if ($student === null) {
            return null;
        }

        $localPath = $this->findLocalPhotoPath((int) $student->id, $student->photo_path);
        if ($localPath !== null) {
            $version = Storage::disk('local')->lastModified($localPath);

            return route('siswa.photo', $student->id) . '?v=' . $version;
        }

        if (! blank($student->photo_path) && str_starts_with((string) $student->photo_path, 'http')) {
            return (string) $student->photo_path;
        }

        return null;
    }

    private function findLocalPhotoPath(int $studentId, ?string $explicitPath = null): ?string
    {
        if ($explicitPath !== null && $explicitPath !== '' && ! str_starts_with($explicitPath, 'http')) {
            if (Storage::disk('local')->exists($explicitPath)) {
                return $explicitPath;
            }
        }

        if (Storage::disk('local')->exists('student-photos')) {
            foreach (Storage::disk('local')->files('student-photos') as $file) {
                if (str_starts_with(basename($file), 'student_' . $studentId . '.')) {
                    return $file;
                }
            }
        }

        return null;
    }

    private function deleteLocalPhotos(int $studentId, ?string $explicitPath = null): void
    {
        if ($explicitPath !== null && $explicitPath !== '' && ! str_starts_with($explicitPath, 'http')) {
            if (Storage::disk('local')->exists($explicitPath)) {
                Storage::disk('local')->delete($explicitPath);
            }
        }

        if (Storage::disk('local')->exists('student-photos')) {
            foreach (Storage::disk('local')->files('student-photos') as $file) {
                if (str_starts_with(basename($file), 'student_' . $studentId . '.')) {
                    Storage::disk('local')->delete($file);
                }
            }
        }
    }

    private function localProfileOverridePath(int $studentId): string
    {
        return 'student-photos/profile_' . $studentId . '.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function readLocalProfileOverride(int $studentId): array
    {
        $path = $this->localProfileOverridePath($studentId);
        if (! Storage::disk('local')->exists($path)) {
            return [];
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
