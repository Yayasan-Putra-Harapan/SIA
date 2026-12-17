<?php

namespace App\Http\Controllers\Grades;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Grades\SaveBulkGradesRequest;
use App\Http\Requests\Grades\UpdateSingleGradeRequest;
use App\Models\AcademicYear;
use App\Models\AssessmentComponent;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Services\AcademicGradeService;
use App\Services\MasterData\MdmRepository;
use App\Services\ReportCardService;
use App\Support\GradeQueryBuilder;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GradeController extends Controller
{
    public function __construct(
        private readonly AcademicGradeService $gradeService,
        private readonly MdmRepository $mdmRepository,
        private readonly ReportCardService $reportCardService
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Grade::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $classrooms = $this->mdmRepository->classrooms();
            $subjects = $this->mdmRepository->subjects();

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classrooms = $classrooms->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
                $subjects = $subjects->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($isGuru) {
                $assignments = $user->resolveTeacherAssignments();
                $assignedClassroomIds = $assignments->pluck('classroom_id')->unique()->all();
                $assignedSubjectIds = $assignments->pluck('subject_id')->unique()->all();
                $classrooms = $classrooms->whereIn('id', $assignedClassroomIds ?: [0]);
                $subjects = $subjects->whereIn('id', $assignedSubjectIds ?: [0]);
            }

            $classrooms = $classrooms->sortBy('name')->values();
            $subjects = $subjects->sortBy('name')->values();
            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();
        } else {
            $classroomsQuery = Classroom::query()->orderBy('name');
            $subjectsQuery = Subject::query()->orderBy('name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
                $subjectsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [0];
                $assignedSubjectIds = $user->teacher?->assignments()->pluck('subject_id')->unique()->all() ?? [0];
                $classroomsQuery->whereIn('id', $assignedClassroomIds ?: [0]);
                $subjectsQuery->whereIn('id', $assignedSubjectIds ?: [0]);
            }

            $classrooms = $classroomsQuery->get(['id', 'education_unit_id', 'name', 'academic_year']);
            $subjects = $subjectsQuery->get(['id', 'education_unit_id', 'code', 'name']);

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
        }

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

        $allFilteredGrades = GradeQueryBuilder::build($effectiveRequest)->get();
        $studentGroups = $allFilteredGrades
            ->groupBy(fn (Grade $g): string => "{$g->student_id}-{$g->semester_id}")
            ->map(function ($rows): array {
                /** @var Grade $first */
                $first = $rows->first();
                $count = $rows->count();
                $avg = $count > 0 ? round((float) $rows->avg('final_score'), 2) : 0.0;
                $belowKkm = $rows->where('is_passed', false)->count();

                return [
                    'group_key' => "{$first->student_id}-{$first->semester_id}",
                    'student_id' => $first->student_id,
                    'student_name' => $first->student?->full_name ?? '-',
                    'nis' => $first->student?->nis ?? '-',
                    'unit_code' => $first->educationUnit?->code ?? '-',
                    'classroom_name' => $first->classroom?->name ?? '-',
                    'semester_name' => $first->semester?->name ?? '-',
                    'academic_year_name' => $first->academicYear?->name ?? '-',
                    'subjects_count' => $count,
                    'average_score' => $avg,
                    'below_kkm_count' => $belowKkm,
                    'items' => $rows->sortBy(fn (Grade $g) => $g->subject?->name ?? '')->values()->map(fn (Grade $g): array => [
                        'id' => $g->id,
                        'subject_id' => $g->subject_id,
                        'subject_code' => $g->subject?->code ?? '-',
                        'subject_name' => $g->subject?->name ?? '-',
                        'final_score' => (float) $g->final_score,
                        'kkm_snapshot' => (float) $g->kkm_snapshot,
                        'is_passed' => (bool) $g->is_passed,
                    ])->all(),
                ];
            })
            ->sortBy('student_name')
            ->values();

        return Inertia::render('grades/index', [
            'grades' => GradeQueryBuilder::build($effectiveRequest)->paginate(12)->withQueryString(),
            'studentGroups' => $studentGroups,
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'classrooms' => $classrooms,
            'subjects' => $subjects,
            'academicYears' => $academicYears,
            'filters' => [
                'search' => (string) $request->string('search'),
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'classroom_id' => (string) $request->string('classroom_id'),
                'subject_id' => (string) $request->string('subject_id'),
                'academic_year_id' => $yearParam,
                'semester_id' => $semesterParam,
                'pass_status' => (string) $request->string('pass_status'),
                'sort_by' => (string) $request->string('sort_by', 'updated_at'),
                'sort_dir' => (string) $request->string('sort_dir', 'desc'),
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canConfigure' => $user->can('configure', Grade::class),
        ]);
    }

    public function input(Request $request): Response
    {
        $this->authorize('viewAny', Grade::class);

        $user = $request->user();
        $isGuru = $user->hasRole(UserRole::GURU);
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            if ($isGuru) {
                $assignments = $user->resolveTeacherAssignments();
                $classrooms = $assignments->pluck('classroom')->filter()->unique('id')->values();
                $subjects = $assignments->pluck('subject')->filter()->unique('id')->values();
                $assignmentPairs = $assignments->map(fn ($a) => [
                    'classroom_id' => $a->classroom_id,
                    'subject_id' => $a->subject_id,
                ])->values();
            } else {
                $classrooms = $this->mdmRepository->classrooms()
                    ->where('is_active', true)
                    ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                    ->sortBy('name')
                    ->values();
                $subjects = $this->mdmRepository->subjects()
                    ->where('is_active', true)
                    ->when(! $isFoundationAdmin, fn ($c) => $c->where('education_unit_id', (int) ($user->education_unit_id ?? 0)))
                    ->sortBy('name')
                    ->values();
                $assignmentPairs = null;
            }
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

            if ($isGuru) {
                $assignments = $user->teacher?->assignments()
                    ->with(['classroom.educationUnit:id,code,name', 'subject:id,code,name,default_kkm'])
                    ->get() ?? collect();

                $classrooms = $assignments->pluck('classroom')->filter()->unique('id')->values();
                $subjects = $assignments->pluck('subject')->filter()->unique('id')->values();
                $assignmentPairs = $assignments->map(fn ($a) => [
                    'classroom_id' => $a->classroom_id,
                    'subject_id' => $a->subject_id,
                ])->values();
            } else {
                $classrooms = Classroom::query()
                    ->with('educationUnit:id,code,name')
                    ->where('is_active', true)
                    ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                    ->orderBy('name')
                    ->get(['id', 'education_unit_id', 'academic_year_id', 'name', 'academic_year']);

                $subjects = Subject::query()
                    ->where('is_active', true)
                    ->when(! $isFoundationAdmin, fn ($q) => $q->where('education_unit_id', $user->education_unit_id ?? 0))
                    ->orderBy('name')
                    ->get(['id', 'education_unit_id', 'code', 'name', 'default_kkm']);

                $assignmentPairs = null;
            }
        }

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));
        $selectedClassroomId = (int) $request->integer('classroom_id');
        $selectedSubjectId = (int) $request->integer('subject_id');

        $roster = [];
        $kkm = null;
        $scale = null;
        $components = [];

        if ($selectedYearId > 0 && $selectedSemesterId > 0 && $selectedClassroomId > 0 && $selectedSubjectId > 0) {
            if (! $user->can('manageForAssignment', [Grade::class, $selectedClassroomId, $selectedSubjectId])) {
                abort(403, 'Anda tidak memiliki penugasan untuk kelas dan mata pelajaran tersebut.');
            }

            $classroom = $isLive
                ? ($this->mdmRepository->findClassroom($selectedClassroomId) ?? abort(404))
                : Classroom::query()->findOrFail($selectedClassroomId);
            $subject = $isLive
                ? ($this->mdmRepository->findSubject($selectedSubjectId) ?? abort(404))
                : Subject::query()->findOrFail($selectedSubjectId);

            $kkm = $this->gradeService->resolveKkm($subject, $selectedYearId);
            $scale = $this->gradeService->resolveScaleForUnit($classroom->education_unit_id);

            $components = AssessmentComponent::query()
                ->where('education_unit_id', $classroom->education_unit_id)
                ->where('is_active', true)
                ->where(function ($q) use ($subject): void {
                    $q->whereNull('subject_id')->orWhere('subject_id', $subject->id);
                })
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'weight']);

            $existingGrades = Grade::query()
                ->where('subject_id', $selectedSubjectId)
                ->where('academic_year_id', $selectedYearId)
                ->where('semester_id', $selectedSemesterId)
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
                    ->get(['id', 'nis', 'nisn', 'full_name', 'status']);

            $roster = $students->map(function (Student $student) use ($existingGrades): array {
                /** @var Grade|null $grade */
                $grade = $existingGrades->get($student->id);

                return [
                    'student_id' => $student->id,
                    'nis' => $student->nis,
                    'full_name' => $student->full_name,
                    'existing_grade_id' => $grade?->id,
                    'final_score' => $grade !== null ? (string) $grade->final_score : '',
                    'component_scores' => $grade?->component_scores ?? [],
                    'notes' => $grade?->notes ?? '',
                    'kkm_snapshot' => $grade?->kkm_snapshot,
                    'is_passed' => $grade?->is_passed,
                ];
            })->values();
        }

        return Inertia::render('grades/input', [
            'academicYears' => $academicYears,
            'classrooms' => $classrooms,
            'subjects' => $subjects,
            'assignmentPairs' => $assignmentPairs,
            'selection' => [
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'classroom_id' => $selectedClassroomId ?: null,
                'subject_id' => $selectedSubjectId ?: null,
            ],
            'roster' => $roster,
            'kkm' => $kkm,
            'scale' => $scale,
            'components' => $components,
        ]);
    }

    public function saveBulk(SaveBulkGradesRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $isLive = $this->mdmRepository->isLiveMode();
        $classroom = $isLive
            ? ($this->mdmRepository->findClassroom((int) $validated['classroom_id']) ?? abort(404))
            : Classroom::query()->findOrFail((int) $validated['classroom_id']);
        $subject = $isLive
            ? ($this->mdmRepository->findSubject((int) $validated['subject_id']) ?? abort(404))
            : Subject::query()->findOrFail((int) $validated['subject_id']);
        $academicYearId = (int) $validated['academic_year_id'];
        $semesterId = (int) $validated['semester_id'];

        $kkm = $this->gradeService->resolveKkm($subject, $academicYearId);
        $teacherId = $user->resolveTeacher()?->id;

        DB::transaction(function () use (
            $validated,
            $classroom,
            $subject,
            $academicYearId,
            $semesterId,
            $kkm,
            $teacherId,
            $user
        ): void {
            foreach ($validated['grades'] as $entry) {
                $finalScore = (float) $entry['final_score'];
                $isPassed = $this->gradeService->isPassed($finalScore, $kkm);

                $existing = Grade::query()
                    ->where('student_id', (int) $entry['student_id'])
                    ->where('subject_id', $subject->id)
                    ->where('academic_year_id', $academicYearId)
                    ->where('semester_id', $semesterId)
                    ->first();

                if ($existing !== null) {
                    $previousScore = (float) $existing->final_score;
                    $previousKkm = (float) $existing->kkm_snapshot;

                    $existing->update([
                        'classroom_id' => $classroom->id,
                        'teacher_id' => $teacherId ?? $existing->teacher_id,
                        'final_score' => $finalScore,
                        'kkm_snapshot' => $kkm,
                        'is_passed' => $isPassed,
                        'component_scores' => $entry['component_scores'] ?? null,
                        'notes' => $entry['notes'] ?? null,
                        'updated_by' => $user->id,
                    ]);

                    if ($previousScore !== $finalScore || $previousKkm !== $kkm) {
                        GradeHistory::create([
                            'grade_id' => $existing->id,
                            'student_id' => $existing->student_id,
                            'subject_id' => $subject->id,
                            'academic_year_id' => $academicYearId,
                            'semester_id' => $semesterId,
                            'previous_score' => $previousScore,
                            'new_score' => $finalScore,
                            'previous_kkm' => $previousKkm,
                            'new_kkm' => $kkm,
                            'changed_by' => $user->id,
                            'reason' => $validated['reason'] ?? 'Pembaruan nilai semester',
                        ]);
                    }
                } else {
                    $grade = Grade::create([
                        'student_id' => (int) $entry['student_id'],
                        'education_unit_id' => $classroom->education_unit_id,
                        'classroom_id' => $classroom->id,
                        'subject_id' => $subject->id,
                        'teacher_id' => $teacherId,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'final_score' => $finalScore,
                        'kkm_snapshot' => $kkm,
                        'is_passed' => $isPassed,
                        'component_scores' => $entry['component_scores'] ?? null,
                        'notes' => $entry['notes'] ?? null,
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);

                    GradeHistory::create([
                        'grade_id' => $grade->id,
                        'student_id' => $grade->student_id,
                        'subject_id' => $subject->id,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'previous_score' => null,
                        'new_score' => $finalScore,
                        'previous_kkm' => null,
                        'new_kkm' => $kkm,
                        'changed_by' => $user->id,
                        'reason' => $validated['reason'] ?? 'Input awal nilai semester',
                    ]);
                }
            }
        });

        foreach (collect($validated['grades'])->pluck('student_id')->map(static fn ($id): int => (int) $id)->unique() as $studentId) {
            $this->reportCardService->syncAfterGradeChange($studentId, $academicYearId, $semesterId, $user);
        }

        return back()->with('success', count($validated['grades']).' nilai akhir siswa berhasil disimpan dan disinkronkan ke rapor.');
    }

    public function show(Request $request, Grade $grade): Response
    {
        $this->authorize('view', $grade);

        $grade->load([
            'student:id,nis,nisn,full_name,status',
            'educationUnit:id,code,name',
            'classroom:id,name,academic_year',
            'subject:id,code,name',
            'academicYear:id,name',
            'semester:id,type,name',
            'teacher:id,full_name',
            'histories.changedByUser:id,name',
        ]);

        return Inertia::render('grades/show', [
            'grade' => $grade,
            'scale' => $this->gradeService->resolveScaleForUnit($grade->education_unit_id),
            'canEdit' => $request->user()->can('update', $grade),
        ]);
    }

    public function update(UpdateSingleGradeRequest $request, Grade $grade): RedirectResponse
    {
        $validated = $request->validated();
        $newScore = (float) $validated['final_score'];
        $kkm = (float) $grade->kkm_snapshot;
        $isPassed = $this->gradeService->isPassed($newScore, $kkm);
        $previousScore = (float) $grade->final_score;

        DB::transaction(function () use ($grade, $newScore, $kkm, $isPassed, $previousScore, $validated, $request): void {
            $grade->update([
                'final_score' => $newScore,
                'is_passed' => $isPassed,
                'notes' => $validated['notes'] ?? $grade->notes,
                'updated_by' => $request->user()->id,
            ]);

            if ($previousScore !== $newScore) {
                GradeHistory::create([
                    'grade_id' => $grade->id,
                    'student_id' => $grade->student_id,
                    'subject_id' => $grade->subject_id,
                    'academic_year_id' => $grade->academic_year_id,
                    'semester_id' => $grade->semester_id,
                    'previous_score' => $previousScore,
                    'new_score' => $newScore,
                    'previous_kkm' => $kkm,
                    'new_kkm' => $kkm,
                    'changed_by' => $request->user()->id,
                    'reason' => $validated['reason'] ?? 'Perubahan nilai individu',
                ]);
            }
        });

        $this->reportCardService->syncAfterGradeChange(
            (int) $grade->student_id,
            (int) $grade->academic_year_id,
            (int) $grade->semester_id,
            $request->user()
        );

        return back()->with('success', 'Nilai akhir siswa berhasil diperbarui dan disinkronkan ke rapor.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Grade::class);

        $grades = GradeQueryBuilder::build($request)->get();

        return response()->streamDownload(function () use ($grades): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'NIS',
                'Nama Siswa',
                'Unit Pendidikan',
                'Kelas',
                'Mata Pelajaran',
                'Tahun Ajaran',
                'Semester',
                'Nilai Akhir',
                'KKM',
                'Status Ketuntasan',
                'Catatan',
            ]);

            foreach ($grades as $grade) {
                fputcsv($handle, [
                    $grade->student?->nis,
                    $grade->student?->full_name,
                    $grade->educationUnit?->code,
                    $grade->classroom?->name,
                    $grade->subject?->name,
                    $grade->academicYear?->name,
                    $grade->semester?->name,
                    $grade->final_score,
                    $grade->kkm_snapshot,
                    $grade->is_passed ? 'Tuntas' : 'Belum Tuntas',
                    $grade->notes,
                ]);
            }

            fclose($handle);
        }, 'rekap-nilai-akademik.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
