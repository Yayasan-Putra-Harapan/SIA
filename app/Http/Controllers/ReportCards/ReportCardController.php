<?php

namespace App\Http\Controllers\ReportCards;

use App\Enums\PromotionDecision;
use App\Enums\ReportCardStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportCards\SaveReportCardRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Extracurricular;
use App\Models\ReportCard;
use App\Models\Semester;
use App\Models\Student;
use App\Services\MasterData\MdmRepository;
use App\Services\ReportCardService;
use App\Support\MasterDataScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class ReportCardController extends Controller
{
    public function __construct(
        private readonly ReportCardService $reportCardService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ReportCard::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);
        $isLive = $this->mdmRepository->isLiveMode();

        $academicYears = $isLive
            ? $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values()
            : AcademicYear::query()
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
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $unitFilter = $isFoundationAdmin
            ? (string) $request->string('education_unit_id')
            : (string) ($user->education_unit_id ?? '');

        $assignedClassroomIds = $isGuru ? $user->assignedClassroomIds() : [];
        $statusFilter = (string) $request->string('status');

        if ($isLive) {
            $activeStudentsByClass = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->groupBy('classroom_id');

            $classrooms = $this->mdmRepository->classrooms()
                ->when($unitFilter !== '' && $unitFilter !== 'all', fn ($c) => $c->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($c) => $c->where('academic_year_id', $selectedYearId))
                ->when($isGuru, fn ($c) => $c->whereIn('id', $assignedClassroomIds ?: [0]))
                ->map(function (Classroom $c) use ($activeStudentsByClass): Classroom {
                    $c->setAttribute('students_count', $activeStudentsByClass->get($c->id, collect())->count());

                    return $c;
                })
                ->sortByDesc('students_count')
                ->values();

            $filteredStudents = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value);

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $filteredStudents = $filteredStudents->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($isGuru) {
                $filteredStudents = $filteredStudents->whereIn('classroom_id', $assignedClassroomIds ?: [0]);
            } elseif ($unitFilter !== '' && $unitFilter !== 'all') {
                $filteredStudents = $filteredStudents->where('education_unit_id', (int) $unitFilter);
            }

            if ($request->filled('classroom_id') && $request->string('classroom_id')->value() !== 'all') {
                $filteredStudents = $filteredStudents->where('classroom_id', $request->integer('classroom_id'));
            }

            if ($request->filled('search')) {
                $needle = mb_strtolower(trim((string) $request->string('search')));
                $filteredStudents = $filteredStudents->filter(fn (Student $s): bool => str_contains(mb_strtolower((string) $s->full_name), $needle)
                    || str_contains(mb_strtolower((string) $s->nis), $needle)
                    || str_contains(mb_strtolower((string) $s->nisn), $needle));
            }

            if ($statusFilter !== '' && $statusFilter !== 'all' && $selectedYearId > 0 && $selectedSemesterId > 0) {
                $existingPeriodCards = ReportCard::query()
                    ->where('academic_year_id', $selectedYearId)
                    ->where('semester_id', $selectedSemesterId)
                    ->pluck('status', 'student_id');

                $filteredStudents = $filteredStudents->filter(function (Student $s) use ($statusFilter, $existingPeriodCards): bool {
                    $cardStatus = $existingPeriodCards->get($s->id);
                    if ($statusFilter === ReportCardStatus::BELUM_LENGKAP->value) {
                        return $cardStatus === null || $cardStatus === ReportCardStatus::BELUM_LENGKAP->value;
                    }

                    return $cardStatus === $statusFilter;
                });
            }

            $filteredStudents = $filteredStudents->sortBy('full_name')->values();
            $page = max(1, $request->integer('page', 1));
            $perPage = 12;
            $students = new LengthAwarePaginator(
                $filteredStudents->forPage($page, $perPage)->values(),
                $filteredStudents->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $classrooms = Classroom::query()
                ->when($unitFilter !== '' && $unitFilter !== 'all', fn ($q) => $q->where('education_unit_id', (int) $unitFilter))
                ->when($selectedYearId > 0, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                ->when($isGuru, fn ($q) => $q->whereIn('id', $assignedClassroomIds ?: [0]))
                ->withCount(['students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value)])
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'name', 'academic_year']);

            $studentsQuery = Student::query()
                ->with([
                    'educationUnit:id,code,name,level',
                    'classroom:id,name,grade_level,academic_year,homeroom_teacher_id',
                    'classroom.homeroomTeacher:id,full_name',
                ])
                ->where('status', StudentStatus::AKTIF->value);

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $studentsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($isGuru) {
                $studentsQuery->whereIn('classroom_id', $assignedClassroomIds ?: [0]);
            } elseif ($unitFilter !== '' && $unitFilter !== 'all') {
                $studentsQuery->where('education_unit_id', (int) $unitFilter);
            }

            if ($request->filled('classroom_id') && $request->string('classroom_id')->value() !== 'all') {
                $studentsQuery->where('classroom_id', $request->integer('classroom_id'));
            }

            if ($request->filled('search')) {
                $search = trim((string) $request->string('search'));
                $studentsQuery->where(function ($q) use ($search): void {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%");
                });
            }

            if ($statusFilter !== '' && $statusFilter !== 'all' && $selectedYearId > 0 && $selectedSemesterId > 0) {
                if ($statusFilter === ReportCardStatus::BELUM_LENGKAP->value) {
                    $studentsQuery->where(function ($q) use ($selectedYearId, $selectedSemesterId): void {
                        $q->whereDoesntHave('educationUnit')
                            ->orWhereExists(function ($sub): void {
                                $sub->selectRaw(1)
                                    ->from('report_cards')
                                    ->whereColumn('report_cards.student_id', 'students.id')
                                    ->where('report_cards.status', ReportCardStatus::BELUM_LENGKAP->value);
                            })
                            ->orWhereNotExists(function ($sub) use ($selectedYearId, $selectedSemesterId): void {
                                $sub->selectRaw(1)
                                    ->from('report_cards')
                                    ->whereColumn('report_cards.student_id', 'students.id')
                                    ->where('report_cards.academic_year_id', $selectedYearId)
                                    ->where('report_cards.semester_id', $selectedSemesterId);
                            });
                    });
                } else {
                    $studentsQuery->whereExists(function ($sub) use ($selectedYearId, $selectedSemesterId, $statusFilter): void {
                        $sub->selectRaw(1)
                            ->from('report_cards')
                            ->whereColumn('report_cards.student_id', 'students.id')
                            ->where('report_cards.academic_year_id', $selectedYearId)
                            ->where('report_cards.semester_id', $selectedSemesterId)
                            ->where('report_cards.status', $statusFilter);
                    });
                }
            }

            $students = $studentsQuery->orderBy('full_name')->paginate(12)->withQueryString();
        }

        $reportCardsByStudent = ($selectedYearId > 0 && $selectedSemesterId > 0 && $students->isNotEmpty())
            ? ReportCard::query()
                ->with('publishedByUser:id,name')
                ->whereIn('student_id', $students->getCollection()->pluck('id'))
                ->where('academic_year_id', $selectedYearId)
                ->where('semester_id', $selectedSemesterId)
                ->get()
                ->keyBy('student_id')
            : collect();

        $rows = $students->through(function (Student $student) use ($reportCardsByStudent, $selectedYearId, $selectedSemesterId): array {
            /** @var ReportCard|null $rc */
            $rc = $reportCardsByStudent->get($student->id);
            $template = $student->educationUnit !== null
                ? $this->reportCardService->resolveTemplateForUnit($student->educationUnit)
                : null;

            $completeness = ($template !== null && $selectedYearId > 0 && $selectedSemesterId > 0)
                ? $this->reportCardService->evaluateCompleteness(
                    $student,
                    $selectedYearId,
                    $selectedSemesterId,
                    $template,
                    $this->reportCardService->buildSubjectRows($student, $selectedYearId, $selectedSemesterId, $template),
                    $rc
                )
                : [
                    'total_subjects' => 0,
                    'graded_subjects' => 0,
                    'grades_complete' => false,
                    'attendance_available' => false,
                    'homeroom_notes_filled' => false,
                    'is_ready_to_publish' => false,
                ];

            $status = $rc?->status ?? ($completeness['is_ready_to_publish']
                ? ReportCardStatus::SIAP_DITERBITKAN->value
                : ReportCardStatus::BELUM_LENGKAP->value);

            return [
                'student' => [
                    'id' => $student->id,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn,
                    'full_name' => $student->full_name,
                    'education_unit' => $student->educationUnit,
                    'classroom' => $student->classroom,
                ],
                'report_card' => $rc ? [
                    'id' => $rc->id,
                    'status' => $rc->status,
                    'status_label' => $rc->statusEnum()->label(),
                    'version' => $rc->version,
                    'is_test_data' => $rc->is_test_data,
                    'published_at' => $rc->published_at?->translatedFormat('d M Y H:i'),
                    'published_by' => $rc->publishedByUser?->name,
                ] : [
                    'id' => null,
                    'status' => $status,
                    'status_label' => (ReportCardStatus::tryFrom($status) ?? ReportCardStatus::BELUM_LENGKAP)->label(),
                    'version' => 1,
                    'is_test_data' => false,
                    'published_at' => null,
                    'published_by' => null,
                ],
                'completeness' => $completeness,
            ];
        });

        return Inertia::render('report-cards/index', [
            'rows' => $rows,
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'statuses' => ReportCardStatus::options(),
            'filters' => [
                'search' => (string) $request->string('search'),
                'education_unit_id' => $unitFilter,
                'classroom_id' => (string) $request->string('classroom_id'),
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'semester_id' => $selectedSemesterId ? (string) $selectedSemesterId : '',
                'status' => $statusFilter,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManageTemplate' => $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH),
            'canPublish' => $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH),
        ]);
    }

    public function preview(Request $request, ?Student $student = null): Response
    {
        $this->authorize('viewAny', ReportCard::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);

        $isLive = $this->mdmRepository->isLiveMode();
        $units = MasterDataScope::accessibleUnits($user);
        $assignedClassroomIds = $isGuru
            ? $user->assignedClassroomIds()
            : [];

        $academicYears = $isLive
            ? $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values()
            : AcademicYear::query()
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
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));
        $selectedSemester = $selectedYear?->semesters->firstWhere('id', $selectedSemesterId);

        $targetStudent = $student;
        if ($targetStudent === null && $request->filled('student_id')) {
            $targetStudent = $isLive
                ? $this->mdmRepository->findStudent($request->integer('student_id'))
                : Student::query()->find($request->integer('student_id'));
        }

        if ($targetStudent !== null) {
            $this->authorize('viewStudentReport', [ReportCard::class, $targetStudent, null]);
        }

        $selectedUnitId = $targetStudent?->education_unit_id
            ?? ($isFoundationAdmin
                ? ($request->integer('education_unit_id') ?: ($units->firstWhere('code', 'SMP')?->id ?? $units->first()?->id))
                : ($user->education_unit_id ?? 0));

        if ($isLive) {
            $activeStudentsByClass = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->groupBy('classroom_id');

            $classrooms = $this->mdmRepository->classrooms()
                ->where('education_unit_id', (int) ($selectedUnitId ?: 0))
                ->when($isGuru, fn ($c) => $c->whereIn('id', $assignedClassroomIds ?: [0]))
                ->when($selectedYearId > 0, fn ($c) => $c->filter(fn (Classroom $cls): bool => (int) $cls->academic_year_id === $selectedYearId
                    || ($targetStudent?->classroom_id && (int) $cls->id === (int) $targetStudent->classroom_id)))
                ->map(function (Classroom $c) use ($activeStudentsByClass): Classroom {
                    $c->setAttribute('students_count', $activeStudentsByClass->get($c->id, collect())->count());

                    return $c;
                })
                ->sortByDesc('students_count')
                ->values();

            $selectedClassroomId = $targetStudent?->classroom_id
                ?? ($request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0));

            $studentsList = $this->mdmRepository->students()
                ->where('education_unit_id', (int) ($selectedUnitId ?: 0))
                ->when($selectedClassroomId > 0, fn ($c) => $c->where('classroom_id', (int) $selectedClassroomId))
                ->when($isGuru, fn ($c) => $c->whereIn('classroom_id', $assignedClassroomIds ?: [0]))
                ->sortBy('full_name')
                ->values();

            if ($targetStudent === null && $studentsList->isNotEmpty()) {
                $targetStudent = $studentsList->first();
            }
        } else {
            $classrooms = Classroom::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->when($isGuru, fn ($q) => $q->whereIn('id', $assignedClassroomIds ?: [0]))
                ->when($selectedYearId > 0, fn ($q) => $q->where(function ($sub) use ($selectedYearId, $targetStudent): void {
                    $sub->where('academic_year_id', $selectedYearId);
                    if ($targetStudent?->classroom_id) {
                        $sub->orWhere('id', $targetStudent->classroom_id);
                    }
                }))
                ->withCount(['students' => fn ($q) => $q->where('status', StudentStatus::AKTIF->value)])
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get(['id', 'education_unit_id', 'name', 'academic_year']);

            $selectedClassroomId = $targetStudent?->classroom_id
                ?? ($request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0));

            $studentsList = Student::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->when($selectedClassroomId > 0, fn ($q) => $q->where('classroom_id', $selectedClassroomId))
                ->when($isGuru, fn ($q) => $q->whereIn('classroom_id', $assignedClassroomIds ?: [0]))
                ->orderBy('full_name')
                ->get(['id', 'nis', 'full_name', 'classroom_id', 'education_unit_id']);

            if ($targetStudent === null && $studentsList->isNotEmpty()) {
                $targetStudent = Student::query()->find($studentsList->first()->id);
            }
        }

        $reportCard = null;
        $document = null;
        $histories = [];
        $canEditNotes = false;
        $canPublish = false;

        if ($targetStudent !== null && $selectedYear !== null && $selectedSemester !== null) {
            $this->authorize('viewStudentReport', [ReportCard::class, $targetStudent, null]);

            $reportCard = ReportCard::query()
                ->with(['histories.changedByUser:id,name', 'publishedByUser:id,name'])
                ->where('student_id', $targetStudent->id)
                ->where('academic_year_id', $selectedYear->id)
                ->where('semester_id', $selectedSemester->id)
                ->first();

            $forceLive = $request->boolean('live');
            $document = $this->reportCardService->resolveDocumentPayload(
                $targetStudent,
                $selectedYear,
                $selectedSemester,
                $reportCard,
                $forceLive
            );

            $histories = $reportCard?->histories->map(static fn ($h): array => [
                'id' => $h->id,
                'action' => $h->action,
                'previous_status' => $h->previous_status,
                'new_status' => $h->new_status,
                'version_number' => $h->version_number,
                'reason' => $h->reason,
                'changed_by' => $h->changedByUser?->name ?? 'Sistem',
                'created_at' => $h->created_at?->translatedFormat('d M Y H:i'),
            ])->all() ?? [];

            $canEditNotes = $user->can('editNotes', [ReportCard::class, $targetStudent]);
            $canPublish = $user->can('publish', [ReportCard::class, $targetStudent]);
        }

        if ($selectedUnitId) {
            $extracurricularCatalog = $isLive
                ? $this->mdmRepository->extracurriculars()
                    ->where('education_unit_id', (int) $selectedUnitId)
                    ->where('is_active', true)
                    ->sortBy('name')
                    ->values()
                : Extracurricular::query()
                    ->where('education_unit_id', $selectedUnitId)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'coach_name']);
        } else {
            $extracurricularCatalog = collect();
        }

        return Inertia::render('report-cards/preview', [
            'document' => $document,
            'reportCard' => $reportCard ? [
                'id' => $reportCard->id,
                'phase_label' => $reportCard->phase_label,
                'homeroom_teacher_name' => $reportCard->homeroom_teacher_name,
                'homeroom_notes' => $reportCard->homeroom_notes,
                'homeroom_recommendation' => $reportCard->homeroom_recommendation,
                'other_notes' => $reportCard->other_notes,
                'promotion_status' => $reportCard->promotion_status,
                'promotion_note' => $reportCard->promotion_note,
                'status' => $reportCard->status,
                'version' => $reportCard->version,
                'is_test_data' => $reportCard->is_test_data,
            ] : null,
            'histories' => $histories,
            'selection' => [
                'education_unit_id' => $selectedUnitId ? (string) $selectedUnitId : '',
                'classroom_id' => $selectedClassroomId ? (string) $selectedClassroomId : '',
                'student_id' => $targetStudent?->id ? (string) $targetStudent->id : '',
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'semester_id' => $selectedSemesterId ? (string) $selectedSemesterId : '',
            ],
            'options' => [
                'units' => $units,
                'classrooms' => $classrooms,
                'students' => $studentsList,
                'academicYears' => $academicYears,
                'promotionDecisions' => PromotionDecision::options(),
                'extracurriculars' => $extracurricularCatalog,
            ],
            'permissions' => [
                'canEditNotes' => $canEditNotes,
                'canPublish' => $canPublish,
                'canManageTemplate' => $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH),
                'canManageExtracurricular' => $selectedUnitId
                    ? $user->can('manageExtracurricular', [ReportCard::class, (int) $selectedUnitId])
                    : false,
            ],
        ]);
    }

    public function save(SaveReportCardRequest $request, Student $student): RedirectResponse
    {
        $this->authorize('editNotes', [ReportCard::class, $student]);

        $validated = $request->validated();
        [$academicYear, $semester] = $this->resolveAcademicPeriodOrFail(
            (int) $validated['academic_year_id'],
            (int) $validated['semester_id']
        );

        $this->reportCardService->saveReportCardDraft(
            $student,
            $academicYear,
            $semester,
            $validated,
            $request->user()
        );

        return back()->with('success', 'Data rapor siswa berhasil disimpan dan status kelengkapan diperbarui.');
    }

    public function publish(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('publish', [ReportCard::class, $student]);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
        ]);

        [$academicYear, $semester] = $this->resolveAcademicPeriodOrFail(
            (int) $validated['academic_year_id'],
            (int) $validated['semester_id']
        );

        $reportCard = $this->reportCardService->publishReportCard(
            $student,
            $academicYear,
            $semester,
            $request->user()
        );

        return back()->with(
            'success',
            sprintf('Rapor %s berhasil diterbitkan (Versi %d).', $student->full_name, $reportCard->version)
        );
    }

    public function downloadPdf(Request $request, Student $student): HttpResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
        ]);

        [$academicYear, $semester] = $this->resolveAcademicPeriodOrDefault(
            ! empty($validated['academic_year_id']) ? (int) $validated['academic_year_id'] : null,
            ! empty($validated['semester_id']) ? (int) $validated['semester_id'] : null
        );

        $reportCard = ReportCard::query()
            ->with('publishedByUser:id,name')
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYear->id)
            ->where('semester_id', $semester->id)
            ->first();

        $this->authorize('viewStudentReport', [ReportCard::class, $student, $reportCard]);

        $pdf = $this->renderStudentPdf($student, $academicYear, $semester, $reportCard);

        $safeStudentName = Str::slug($student->full_name);
        $safeSemester = Str::slug($semester->name);
        $filename = sprintf('Rapor_%s_%s_%s.pdf', $student->nis ?: $student->id, $safeStudentName, $safeSemester);

        if ($request->boolean('inline')) {
            return $pdf->stream($filename);
        }

        return $pdf->download($filename);
    }

    public function downloadClassZip(Request $request, Classroom $classroom): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('viewAny', ReportCard::class);

        $user = $request->user();
        if ($user->hasRole(UserRole::ADMIN_SEKOLAH) && (int) $user->education_unit_id !== (int) $classroom->education_unit_id) {
            abort(403, 'Anda tidak berwenang mengunduh rapor kelas unit pendidikan lain.');
        }
        if ($user->hasRole(UserRole::GURU) && ! $user->canAccessClassroom($classroom->id)) {
            abort(403, 'Anda hanya dapat mengunduh rapor kelas yang Anda ampu.');
        }

        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
        ]);

        [$academicYear, $semester] = $this->resolveAcademicPeriodOrDefault(
            ! empty($validated['academic_year_id']) ? (int) $validated['academic_year_id'] : null,
            ! empty($validated['semester_id']) ? (int) $validated['semester_id'] : null
        );

        $students = $this->mdmRepository->isLiveMode()
            ? $this->mdmRepository->students()
                ->where('classroom_id', (int) $classroom->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->sortBy('full_name')
                ->values()
            : Student::query()
                ->where('classroom_id', $classroom->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->orderBy('full_name')
                ->get();

        if ($students->isEmpty()) {
            return back()->with('error', 'Tidak ada siswa aktif di kelas ini untuk diunduh sebagai ZIP.');
        }

        $reportCardsByStudent = ReportCard::query()
            ->with('publishedByUser:id,name')
            ->whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $academicYear->id)
            ->where('semester_id', $semester->id)
            ->get()
            ->keyBy('student_id');

        $tempDir = storage_path('app/temp');
        File::ensureDirectoryExists($tempDir);

        $safeClass = Str::slug($classroom->name);
        $safeSem = Str::slug($semester->name);
        $zipFilename = sprintf('Rapor_Kelas_%s_%s.zip', $safeClass, $safeSem);
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . uniqid('rapor_', true) . '.zip';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'Gagal membuat arsip ZIP rapor kelas.');
        }

        foreach ($students as $student) {
            /** @var ReportCard|null $reportCard */
            $reportCard = $reportCardsByStudent->get($student->id);
            $pdf = $this->renderStudentPdf($student, $academicYear, $semester, $reportCard);
            $pdfFilename = sprintf('Rapor_%s_%s.pdf', $student->nis ?: $student->id, Str::slug($student->full_name));
            $zip->addFromString($pdfFilename, $pdf->output());
        }

        $zip->close();

        return response()->download($zipPath, $zipFilename)->deleteFileAfterSend(true);
    }

    public function publishClassroom(Request $request, Classroom $classroom): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH)) {
            abort(403);
        }
        if ($user->hasRole(UserRole::ADMIN_SEKOLAH) && (int) $user->education_unit_id !== (int) $classroom->education_unit_id) {
            abort(403, 'Anda tidak berwenang menerbitkan rapor kelas unit lain.');
        }

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
        ]);

        [$academicYear, $semester] = $this->resolveAcademicPeriodOrFail(
            (int) $validated['academic_year_id'],
            (int) $validated['semester_id']
        );

        $students = $this->mdmRepository->isLiveMode()
            ? $this->mdmRepository->students()
                ->where('classroom_id', (int) $classroom->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->sortBy('full_name')
                ->values()
            : Student::query()
                ->with(['educationUnit', 'classroom.homeroomTeacher'])
                ->where('classroom_id', $classroom->id)
                ->where('status', StudentStatus::AKTIF->value)
                ->orderBy('full_name')
                ->get();

        $publishedCount = 0;
        $skippedCount = 0;

        foreach ($students as $student) {
            $existing = ReportCard::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('semester_id', $semester->id)
                ->first();

            $doc = $this->reportCardService->resolveDocumentPayload($student, $academicYear, $semester, $existing);
            $comp = $doc['completeness'];

            if (! $comp['grades_complete'] || ! $comp['attendance_available']) {
                $skippedCount++;
                continue;
            }

            if (! $comp['homeroom_notes_filled']) {
                $this->reportCardService->saveReportCardDraft($student, $academicYear, $semester, [
                    'homeroom_notes' => 'Menunjukkan perkembangan akademik dan sikap belajar yang baik pada semester ini.',
                    'homeroom_recommendation' => 'Pertahankan kedisiplinan serta terus tingkatkan prestasi pada semester berikutnya.',
                ], $user);
            }

            $this->reportCardService->publishReportCard($student, $academicYear, $semester, $user);
            $publishedCount++;
        }

        if ($publishedCount === 0) {
            return back()->with('error', "Belum ada rapor di kelas {$classroom->name} yang nilai dan absensinya lengkap untuk diterbitkan ({$skippedCount} siswa belum lengkap).");
        }

        $msg = "Berhasil menerbitkan {$publishedCount} rapor siswa di {$classroom->name}.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} siswa dilewati karena nilai/absensi belum lengkap).";
        }

        return back()->with('success', $msg);
    }

    private function renderStudentPdf(
        Student $student,
        AcademicYear $academicYear,
        Semester $semester,
        ?ReportCard $reportCard = null
    ): \Barryvdh\DomPDF\PDF {
        $document = $this->reportCardService->resolveDocumentPayload(
            $student,
            $academicYear,
            $semester,
            $reportCard
        );

        $logoDataUri = null;
        $logoRelative = ltrim((string) ($document['template']['logo_path'] ?? '/images/logo.png'), '/');
        $logoFullPath = public_path($logoRelative);
        if (! is_file($logoFullPath)) {
            $logoFullPath = public_path('images/logo.png');
        }
        if (is_file($logoFullPath)) {
            $mime = Str::endsWith(strtolower($logoFullPath), '.webp') ? 'image/webp' : 'image/png';
            $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($logoFullPath));
        }

        return Pdf::loadView('pdf.report-card', [
            'document' => $document,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'portrait');
    }

    /**
     * @return array{0: AcademicYear, 1: Semester}
     */
    private function resolveAcademicPeriodOrFail(int $academicYearId, int $semesterId): array
    {
        if ($this->mdmRepository->isLiveMode()) {
            $academicYear = $this->mdmRepository->findAcademicYear($academicYearId) ?? abort(404);
            $semester = $this->mdmRepository->findSemester($semesterId);
            if ($semester === null || (int) $semester->academic_year_id !== (int) $academicYear->id) {
                abort(404);
            }

            return [$academicYear, $semester];
        }

        $academicYear = AcademicYear::query()->findOrFail($academicYearId);
        $semester = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->findOrFail($semesterId);

        return [$academicYear, $semester];
    }

    /**
     * @return array{0: AcademicYear, 1: Semester}
     */
    private function resolveAcademicPeriodOrDefault(?int $academicYearId, ?int $semesterId): array
    {
        if ($this->mdmRepository->isLiveMode()) {
            $academicYear = $academicYearId !== null
                ? ($this->mdmRepository->findAcademicYear($academicYearId) ?? abort(404))
                : ($this->mdmRepository->activeAcademicYear() ?? abort(404));

            if ($semesterId !== null) {
                $semester = $this->mdmRepository->findSemester($semesterId);
                if ($semester === null || (int) $semester->academic_year_id !== (int) $academicYear->id) {
                    abort(404);
                }
            } else {
                $semester = $academicYear->semesters->firstWhere('is_active', true)
                    ?? $academicYear->semesters->first()
                    ?? abort(404);
            }

            return [$academicYear, $semester];
        }

        $academicYear = $academicYearId !== null
            ? AcademicYear::query()->findOrFail($academicYearId)
            : (AcademicYear::query()->where('is_active', true)->first() ?? AcademicYear::query()->orderByDesc('id')->firstOrFail());

        $semester = $semesterId !== null
            ? Semester::query()->where('academic_year_id', $academicYear->id)->findOrFail($semesterId)
            : ($academicYear->semesters()->where('is_active', true)->first() ?? $academicYear->semesters()->firstOrFail());

        return [$academicYear, $semester];
    }
}
