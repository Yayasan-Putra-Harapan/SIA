<?php

namespace App\Http\Controllers\Grades;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\Student;
use App\Services\AcademicGradeService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GradeRecapController extends Controller
{
    public function __construct(
        private readonly AcademicGradeService $gradeService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->authorize('viewAny', Grade::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $students = $this->mdmRepository->students();
            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $students = $students->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($user->hasRole(UserRole::GURU)) {
                $classroomIds = $user->assignedClassroomIds();
                $students = $students->whereIn('classroom_id', $classroomIds !== [] ? $classroomIds : [0]);
            }
            $students = $students->sortBy('full_name')->values();

            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            $selectedStudentId = (int) ($request->integer('student_id') ?: ($students->first()?->id ?? 0));
            $selectedStudent = null;
            if ($selectedStudentId > 0) {
                $selectedStudent = $this->mdmRepository->findStudent($selectedStudentId) ?? abort(404);
                $this->authorize('view', $selectedStudent);
            }
        } else {
            $studentsQuery = Student::query()
                ->with(['educationUnit:id,code,name,level', 'classroom:id,name,academic_year'])
                ->orderBy('full_name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $studentsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($user->hasRole(UserRole::GURU)) {
                $classroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
                $studentsQuery->whereIn('classroom_id', $classroomIds !== [] ? $classroomIds : [0]);
            }

            $students = $studentsQuery->get(['id', 'education_unit_id', 'classroom_id', 'nis', 'nisn', 'full_name', 'status']);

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

            $selectedStudentId = (int) ($request->integer('student_id') ?: ($students->first()?->id ?? 0));
            $selectedStudent = null;

            if ($selectedStudentId > 0) {
                $selectedStudent = Student::with([
                    'educationUnit:id,code,name,level',
                    'classroom:id,name,academic_year',
                ])->findOrFail($selectedStudentId);

                $this->authorize('view', $selectedStudent);
            }
        }

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $currentYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $currentYear = $academicYears->firstWhere('id', $currentYearId);
        $activeSemester = $currentYear?->semesters->firstWhere('is_active', true) ?? $currentYear?->semesters->first();
        $currentSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $previousYearId = $request->integer('previous_academic_year_id') ?: null;
        $previousSemesterId = $request->integer('previous_semester_id') ?: null;

        $comparison = null;
        $historicalGrades = [];

        if ($selectedStudent !== null && $currentYearId > 0 && $currentSemesterId > 0) {
            $comparison = $this->gradeService->compareStudentSemesters(
                $selectedStudent,
                $currentYearId,
                $currentSemesterId,
                $previousYearId,
                $previousSemesterId
            );

            $historicalGrades = Grade::query()
                ->with(['subject:id,code,name', 'classroom:id,name,academic_year', 'academicYear:id,name', 'semester:id,type,name'])
                ->where('student_id', $selectedStudent->id)
                ->orderByDesc('academic_year_id')
                ->orderByDesc('semester_id')
                ->orderBy('subject_id')
                ->get();
        }

        return Inertia::render('grades/recap', [
            'students' => $students,
            'academicYears' => $academicYears,
            'selectedStudent' => $selectedStudent,
            'selection' => [
                'student_id' => $selectedStudent?->id,
                'academic_year_id' => $currentYearId ?: null,
                'semester_id' => $currentSemesterId ?: null,
                'previous_academic_year_id' => $previousYearId,
                'previous_semester_id' => $previousSemesterId,
            ],
            'comparison' => $comparison,
            'historicalGrades' => $historicalGrades,
        ]);
    }
}
