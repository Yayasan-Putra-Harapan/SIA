<?php

namespace App\Http\Controllers\Siswa;

use App\Enums\ReportCardStatus;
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
        if ($this->mdmRepository->isLiveMode()) {
            return back()->with('success', 'Permintaan pembaruan kontak dicatat. Data induk siswa dikelola terpusat di MDM.');
        }

        $photoPath = $student->photo_path;

        if ($request->hasFile('photo')) {
            if ($photoPath !== null && Storage::disk('local')->exists($photoPath)) {
                Storage::disk('local')->delete($photoPath);
            }
            $photoPath = $request->file('photo')->store('student-photos', 'local');
        }

        $student->update([
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'photo_path' => $photoPath,
        ]);

        return back()->with('success', 'Profil dan kontak pribadi Anda berhasil diperbarui.');
    }

    public function photo(Request $request, Student $student): BinaryFileResponse
    {
        $this->authorize('view', $student);

        if ($student->photo_path === null || ! Storage::disk('local')->exists($student->photo_path)) {
            abort(404, 'Foto siswa tidak ditemukan.');
        }

        return response()->file(Storage::disk('local')->path($student->photo_path));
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
        $historicalGrades = [];

        if ($student !== null && $selectedYearId > 0 && $selectedSemesterId > 0) {
            $summary = $this->gradeService->calculateStudentSemesterSummary($student, $selectedYearId, $selectedSemesterId);
            $historicalGrades = Grade::query()
                ->with(['subject:id,code,name', 'classroom:id,name,academic_year', 'academicYear:id,name', 'semester:id,type,name'])
                ->where('student_id', $student->id)
                ->orderByDesc('academic_year_id')
                ->orderByDesc('semester_id')
                ->orderBy('subject_id')
                ->get();
        }

        return Inertia::render('siswa/grades', [
            'student' => $student,
            'academicYears' => $academicYears,
            'selection' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
            ],
            'summary' => $summary,
            'historicalGrades' => $historicalGrades,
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
        $records = [];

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
        if ($student === null || blank($student->photo_path)) {
            return null;
        }

        if (str_starts_with((string) $student->photo_path, 'http')) {
            return (string) $student->photo_path;
        }

        return route('siswa.photo', $student->id) . '?v=' . $student->updated_at?->timestamp;
    }
}
