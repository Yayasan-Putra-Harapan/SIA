<?php

namespace App\Http\Controllers\ReportCards;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Extracurricular;
use App\Models\ReportCard;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExtracurricularController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ReportCard::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);
        $units = MasterDataScope::accessibleUnits($user);
        $isLive = $this->mdmRepository->isLiveMode();

        $selectedUnitId = $isFoundationAdmin
            ? ($request->integer('education_unit_id') ?: ($units->firstWhere('code', 'SMP')?->id ?? $units->first()?->id ?? 0))
            : ($user->education_unit_id ?? 0);

        if ($isLive) {
            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
            $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
            $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
            $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
            $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

            $assignedClassroomIds = $isGuru ? $user->assignedClassroomIds() : [];

            $classrooms = $this->mdmRepository->classrooms()
                ->where('education_unit_id', (int) ($selectedUnitId ?: 0))
                ->when($isGuru, fn ($c) => $c->whereIn('id', $assignedClassroomIds ?: [0]))
                ->sortBy('name')
                ->values();

            $selectedClassroomId = $request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0);

            $students = $this->mdmRepository->students()
                ->where('education_unit_id', (int) ($selectedUnitId ?: 0))
                ->where('status', StudentStatus::AKTIF->value)
                ->when($selectedClassroomId > 0, fn ($c) => $c->where('classroom_id', $selectedClassroomId))
                ->when($isGuru, fn ($c) => $c->whereIn('classroom_id', $assignedClassroomIds ?: [0]))
                ->sortBy('full_name')
                ->values();

            $extracurriculars = $this->mdmRepository->extracurriculars()
                ->where('education_unit_id', (int) ($selectedUnitId ?: 0))
                ->sortBy('name')
                ->values();

            $classroomStudentIds = ($selectedClassroomId > 0 && $request->filled('classroom_id'))
                ? $students->pluck('id')->all()
                : null;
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
            $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
            $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
            $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

            $assignedClassroomIds = $isGuru
                ? ($user->teacher?->assignments()->pluck('classroom_id')->unique()->values()->all() ?? [])
                : [];

            $classrooms = Classroom::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->when($isGuru, fn ($q) => $q->whereIn('id', $assignedClassroomIds ?: [0]))
                ->orderBy('name')
                ->get(['id', 'name', 'academic_year']);

            $selectedClassroomId = $request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0);

            $students = Student::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->where('status', StudentStatus::AKTIF->value)
                ->when($selectedClassroomId > 0, fn ($q) => $q->where('classroom_id', $selectedClassroomId))
                ->when($isGuru, fn ($q) => $q->whereIn('classroom_id', $assignedClassroomIds ?: [0]))
                ->orderBy('full_name')
                ->get(['id', 'nis', 'full_name', 'classroom_id']);

            $extracurriculars = Extracurricular::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->orderBy('name')
                ->get();

            $classroomStudentIds = ($selectedClassroomId > 0 && $request->filled('classroom_id'))
                ? $students->pluck('id')->all()
                : null;
        }

        $recordsQuery = ($selectedYearId > 0 && $selectedSemesterId > 0)
            ? StudentExtracurricular::query()
                ->with([
                    'student:id,nis,full_name,classroom_id',
                    'student.classroom:id,name',
                    'extracurricular:id,name,coach_name',
                    'reviewedByUser:id,name',
                ])
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->where('academic_year_id', $selectedYearId)
                ->where('semester_id', $selectedSemesterId)
                ->when($classroomStudentIds !== null, function ($q) use ($classroomStudentIds): void {
                    $q->whereIn('student_id', $classroomStudentIds !== [] ? $classroomStudentIds : [0]);
                })
                ->when(
                    $request->filled('status') && in_array($request->string('status')->value(), ['pending', 'approved', 'rejected'], true),
                    fn ($q) => $q->where('status', $request->string('status')->value())
                )
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
                ->orderByDesc('id')
                ->get()
            : collect();

        $records = $recordsQuery;

        $pendingCount = ($selectedYearId > 0 && $selectedSemesterId > 0)
            ? StudentExtracurricular::query()
                ->where('education_unit_id', $selectedUnitId ?: 0)
                ->where('academic_year_id', $selectedYearId)
                ->where('semester_id', $selectedSemesterId)
                ->where('status', 'pending')
                ->count()
            : 0;

        $accessibleUnitIds = $units->pluck('id')->map(fn ($id) => (int) $id)->filter()->values()->all();
        $guruStudentIds = null;
        if ($isGuru) {
            $assignedIds = $user->assignedClassroomIds();
            $guruStudentIds = $isLive
                ? $this->mdmRepository->students()
                    ->whereIn('classroom_id', $assignedIds !== [] ? $assignedIds : [0])
                    ->pluck('id')
                    ->all()
                : Student::query()
                    ->whereIn('classroom_id', $assignedIds !== [] ? $assignedIds : [0])
                    ->pluck('id')
                    ->all();
        }

        $pendingRecords = StudentExtracurricular::query()
            ->with([
                'student:id,nis,full_name,classroom_id,education_unit_id',
                'student.classroom:id,name',
                'educationUnit:id,code,name',
                'extracurricular:id,name,coach_name',
                'academicYear:id,name',
                'semester:id,type,name',
            ])
            ->where('status', 'pending')
            ->whereIn('education_unit_id', $accessibleUnitIds !== [] ? $accessibleUnitIds : [0])
            ->when($guruStudentIds !== null, function ($q) use ($guruStudentIds): void {
                $q->whereIn('student_id', $guruStudentIds !== [] ? $guruStudentIds : [0]);
            })
            ->orderByDesc('id')
            ->get();

        return Inertia::render('report-cards/extracurriculars', [
            'units' => $units,
            'isFoundationAdmin' => $isFoundationAdmin,
            'academicYears' => $academicYears,
            'classrooms' => $classrooms,
            'students' => $students,
            'extracurriculars' => $extracurriculars,
            'records' => $records,
            'pendingCount' => $pendingCount,
            'pendingRecords' => $pendingRecords,
            'totalPendingCount' => $pendingRecords->count(),
            'selection' => [
                'education_unit_id' => $selectedUnitId ? (string) $selectedUnitId : '',
                'classroom_id' => $request->filled('classroom_id') ? (string) $selectedClassroomId : '',
                'academic_year_id' => $selectedYearId ? (string) $selectedYearId : '',
                'semester_id' => $selectedSemesterId ? (string) $selectedSemesterId : '',
                'status' => (string) $request->string('status', 'all'),
            ],
            'canManageCatalog' => $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH),
        ]);
    }

    public function storeCatalog(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'education_unit_id' => ['required', 'integer', 'exists:education_units,id'],
            'name' => ['required', 'string', 'max:120'],
            'coach_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $request->user()->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH)) {
            abort(403, 'Hanya Admin yang dapat menambah master kegiatan ekstrakurikuler.');
        }

        if (
            $request->user()->hasRole(UserRole::ADMIN_SEKOLAH)
            && (int) $request->user()->education_unit_id !== (int) $validated['education_unit_id']
        ) {
            abort(403, 'Anda tidak berhak menambah ekstrakurikuler untuk unit lain.');
        }

        Extracurricular::create([
            ...$validated,
            'is_active' => true,
        ]);

        return back()->with('success', 'Kegiatan ekstrakurikuler baru berhasil ditambahkan.');
    }

    public function toggleCatalog(Request $request, Extracurricular $extracurricular): RedirectResponse
    {
        if (! $request->user()->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH)) {
            abort(403);
        }

        if (
            $request->user()->hasRole(UserRole::ADMIN_SEKOLAH)
            && (int) $request->user()->education_unit_id !== (int) $extracurricular->education_unit_id
        ) {
            abort(403);
        }

        $extracurricular->update(['is_active' => ! $extracurricular->is_active]);

        return back()->with('success', 'Status kegiatan ekstrakurikuler berhasil diperbarui.');
    }

    public function storeStudentRecord(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'extracurricular_id' => ['required', 'integer', 'exists:extracurriculars,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'participation_note' => ['nullable', 'string', 'max:120'],
            'predicate' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'coach_name_override' => ['nullable', 'string', 'max:120'],
        ]);

        if ($this->mdmRepository->isLiveMode()) {
            $student = $this->mdmRepository->findStudent((int) $validated['student_id']) ?? abort(404);
            $extracurricular = $this->mdmRepository->findExtracurricular((int) $validated['extracurricular_id']) ?? abort(404);
            $semester = $this->mdmRepository->findSemester((int) $validated['semester_id']);
            if ($semester === null || (int) $semester->academic_year_id !== (int) $validated['academic_year_id']) {
                abort(404);
            }
        } else {
            $student = Student::query()->findOrFail((int) $validated['student_id']);
            $extracurricular = Extracurricular::query()->findOrFail((int) $validated['extracurricular_id']);

            Semester::query()
                ->where('academic_year_id', (int) $validated['academic_year_id'])
                ->findOrFail((int) $validated['semester_id']);
        }

        if ((int) $student->education_unit_id !== (int) $extracurricular->education_unit_id) {
            abort(422, 'Ekstrakurikuler harus berasal dari unit pendidikan yang sama dengan siswa.');
        }

        $this->authorize('manageExtracurricular', [ReportCard::class, (int) $student->education_unit_id]);

        StudentExtracurricular::updateOrCreate(
            [
                'student_id' => $student->id,
                'extracurricular_id' => $extracurricular->id,
                'academic_year_id' => (int) $validated['academic_year_id'],
                'semester_id' => (int) $validated['semester_id'],
            ],
            [
                'education_unit_id' => $student->education_unit_id,
                'participation_note' => $validated['participation_note'] ?? null,
                'predicate' => $validated['predicate'] ?? null,
                'description' => $validated['description'] ?? null,
                'coach_name_override' => $validated['coach_name_override'] ?? null,
                'status' => 'approved',
                'rejection_reason' => null,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]
        );

        return back()->with('success', 'Data ekstrakurikuler siswa berhasil disimpan dan disetujui.');
    }

    public function reviewStudentRecord(Request $request, StudentExtracurricular $studentExtracurricular): RedirectResponse
    {
        $this->authorize('manageExtracurricular', [ReportCard::class, (int) $studentExtracurricular->education_unit_id]);

        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:approved,rejected'],
            'participation_note' => ['nullable', 'string', 'max:120'],
            'predicate' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'rejected' && blank($validated['rejection_reason'] ?? null)) {
            return back()->withErrors(['rejection_reason' => 'Alasan penolakan wajib diisi saat menolak pendaftaran.']);
        }

        $studentExtracurricular->update([
            'status' => $validated['decision'],
            'participation_note' => $validated['participation_note'] ?? $studentExtracurricular->participation_note,
            'predicate' => $validated['predicate'] ?? $studentExtracurricular->predicate,
            'description' => $validated['description'] ?? $studentExtracurricular->description,
            'rejection_reason' => $validated['decision'] === 'rejected' ? $validated['rejection_reason'] : null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with(
            'success',
            $validated['decision'] === 'approved'
                ? 'Pendaftaran ekstrakurikuler siswa telah di-ACC.'
                : 'Pendaftaran ekstrakurikuler siswa ditolak.'
        );
    }

    public function destroyStudentRecord(Request $request, StudentExtracurricular $studentExtracurricular): RedirectResponse
    {
        $this->authorize('manageExtracurricular', [ReportCard::class, (int) $studentExtracurricular->education_unit_id]);

        $studentExtracurricular->delete();

        return back()->with('success', 'Catatan ekstrakurikuler siswa dihapus.');
    }
}
