<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Student;
use App\Services\AcademicAttendanceService;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceRecapController extends Controller
{
    public function __construct(
        private readonly AcademicAttendanceService $attendanceService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function __invoke(Request $request): Response|StreamedResponse
    {
        $this->authorize('viewAny', Attendance::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $isGuru = $user->hasRole(UserRole::GURU);
        $isLive = $this->mdmRepository->isLiveMode();

        $selectedUnitId = $isFoundationAdmin
            ? ((string) $request->string('education_unit_id') !== '' && (string) $request->string('education_unit_id') !== 'all'
                ? $request->integer('education_unit_id')
                : null)
            : ($user->education_unit_id ?? 0);

        $allowedPeriods = ['harian', 'mingguan', 'bulanan', 'semester', 'tahun_ajaran'];
        $periodType = (string) $request->string('period_type', 'semester');
        if (! in_array($periodType, $allowedPeriods, true)) {
            $periodType = 'semester';
        }

        $selectedDate = trim((string) $request->string('date')) ?: now()->toDateString();
        $selectedMonth = trim((string) $request->string('month')) ?: now()->format('Y-m');
        $selectedClassroomId = (string) $request->string('classroom_id');
        $search = trim((string) $request->string('search'));

        if ($isLive) {
            $academicYears = $this->mdmRepository->academicYears()
                ->filter(fn (AcademicYear $y): bool => $isFoundationAdmin || $y->education_unit_id === null || (int) $y->education_unit_id === (int) ($user->education_unit_id ?? 0))
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            $classrooms = $this->mdmRepository->classrooms();
            $students = $this->mdmRepository->students()->where('status', StudentStatus::AKTIF->value);

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classrooms = $classrooms->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
                $students = $students->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->assignedClassroomIds();
                $classrooms = $classrooms->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
                $students = $students->whereIn('classroom_id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            } elseif ($selectedUnitId !== null && $isFoundationAdmin) {
                $classrooms = $classrooms->where('education_unit_id', (int) $selectedUnitId);
                $students = $students->where('education_unit_id', (int) $selectedUnitId);
            }

            if ($selectedClassroomId !== '' && $selectedClassroomId !== 'all') {
                $students = $students->where('classroom_id', (int) $selectedClassroomId);
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $students = $students->filter(fn (Student $s): bool => str_contains(mb_strtolower((string) $s->full_name), $needle)
                    || str_contains(mb_strtolower((string) $s->nis), $needle));
            }

            $classrooms = $classrooms->sortBy('name')->values();
            $students = $students->sortBy('full_name')->values();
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

            $classroomsQuery = Classroom::query()
                ->with('educationUnit:id,code,name,level')
                ->orderBy('name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $classroomsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
                $classroomsQuery->whereIn('id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            }

            if ($selectedUnitId !== null && $isFoundationAdmin) {
                $classroomsQuery->where('education_unit_id', $selectedUnitId);
            }

            $classrooms = $classroomsQuery->get(['id', 'education_unit_id', 'name', 'academic_year']);

            $studentsQuery = Student::query()
                ->with(['educationUnit:id,code,name,level', 'classroom:id,name,academic_year'])
                ->where('status', StudentStatus::AKTIF->value)
                ->orderBy('full_name');

            if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
                $studentsQuery->where('education_unit_id', $user->education_unit_id ?? 0);
            } elseif ($isGuru) {
                $assignedClassroomIds = $user->teacher?->assignments()->pluck('classroom_id')->unique()->all() ?? [];
                $studentsQuery->whereIn('classroom_id', $assignedClassroomIds !== [] ? $assignedClassroomIds : [0]);
            } elseif ($selectedUnitId !== null) {
                $studentsQuery->where('education_unit_id', $selectedUnitId);
            }

            if ($selectedClassroomId !== '' && $selectedClassroomId !== 'all') {
                $studentsQuery->where('classroom_id', (int) $selectedClassroomId);
            }

            if ($search !== '') {
                $studentsQuery->where(function ($q) use ($search): void {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            }

            $students = $studentsQuery->get(['id', 'education_unit_id', 'classroom_id', 'nis', 'full_name', 'status']);
        }

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = (int) ($request->integer('academic_year_id') ?: ($activeYear?->id ?? 0));
        $selectedYear = $academicYears->firstWhere('id', $selectedYearId);
        $activeSemester = $selectedYear?->semesters->firstWhere('is_active', true) ?? $selectedYear?->semesters->first();
        $selectedSemesterId = (int) ($request->integer('semester_id') ?: ($activeSemester?->id ?? 0));

        $periodParams = [
            'academic_year_id' => $selectedYearId ?: null,
            'semester_id' => $selectedSemesterId ?: null,
            'date' => $selectedDate,
            'month' => $selectedMonth,
        ];

        $studentIds = $students->pluck('id')->all();
        $recordsByStudent = collect();

        if ($studentIds !== []) {
            $recordsQuery = Attendance::query()->whereIn('student_id', $studentIds);
            $this->attendanceService->applyPeriodFilter($recordsQuery, $periodType, $periodParams);

            $recordsByStudent = $recordsQuery
                ->orderBy('attendance_date')
                ->orderBy('id')
                ->get(['id', 'student_id', 'attendance_date', 'status'])
                ->groupBy('student_id');
        }

        $studentRecaps = $students->map(function (Student $student) use ($recordsByStudent, $periodType, $periodParams): array {
            $summary = $this->attendanceService->aggregateRecords(
                $recordsByStudent->get($student->id, collect()),
                $student,
                $periodType,
                $periodParams
            );

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'full_name' => $student->full_name,
                'unit_code' => $student->educationUnit?->code,
                'unit_name' => $student->educationUnit?->name,
                'unit_level' => $student->educationUnit?->level,
                'classroom_id' => $student->classroom_id,
                'classroom_name' => $student->classroom?->name,
                ...$summary,
            ];
        })->values();

        $classroomRecaps = $studentRecaps
            ->filter(fn (array $row): bool => $row['classroom_id'] !== null)
            ->groupBy('classroom_id')
            ->map(function ($rows): array {
                $first = $rows->first();
                $hadirCount = $rows->sum('hadir_count');
                $sakitCount = $rows->sum('sakit_count');
                $izinCount = $rows->sum('izin_count');
                $alpaCount = $rows->sum('alpa_count');
                $validDaysCount = $rows->sum('valid_days_count');
                $percentage = $validDaysCount > 0 ? round(($hadirCount / $validDaysCount) * 100, 2) : null;

                return [
                    'classroom_id' => $first['classroom_id'],
                    'classroom_name' => $first['classroom_name'],
                    'unit_code' => $first['unit_code'],
                    'student_count' => $rows->count(),
                    'students_with_data_count' => $rows->where('has_data', true)->count(),
                    'hadir_count' => $hadirCount,
                    'sakit_count' => $sakitCount,
                    'izin_count' => $izinCount,
                    'alpa_count' => $alpaCount,
                    'valid_days_count' => $validDaysCount,
                    'attendance_percentage' => $percentage,
                    'has_data' => $validDaysCount > 0,
                    'data_status' => $validDaysCount > 0 ? 'available' : 'unavailable',
                ];
            })
            ->sortBy('classroom_name')
            ->values();

        if ((string) $request->string('export') === 'csv') {
            return $this->streamRecapCsv($studentRecaps, $periodType);
        }

        return Inertia::render('attendance/recap', [
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'studentRecaps' => $studentRecaps,
            'classroomRecaps' => $classroomRecaps,
            'riskEligibleLevels' => EducationUnit::riskAnalysisLevels(),
            'filters' => [
                'search' => $search,
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'classroom_id' => $selectedClassroomId,
                'academic_year_id' => $selectedYearId ?: null,
                'semester_id' => $selectedSemesterId ?: null,
                'period_type' => $periodType,
                'date' => $selectedDate,
                'month' => $selectedMonth,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
        ]);
    }

    private function streamRecapCsv($studentRecaps, string $periodType): StreamedResponse
    {
        return response()->streamDownload(function () use ($studentRecaps, $periodType): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'NIS',
                'Nama Siswa',
                'Unit',
                'Kelas',
                'Periode',
                'Hadir',
                'Sakit',
                'Izin',
                'Alpa',
                'Hari Efektif Tercatat',
                'Persentase Kehadiran (%)',
                'Status Data',
                'Layak Risk Scoring',
            ]);

            foreach ($studentRecaps as $row) {
                fputcsv($handle, [
                    $row['nis'],
                    $row['full_name'],
                    $row['unit_code'],
                    $row['classroom_name'],
                    $periodType,
                    $row['hadir_count'],
                    $row['sakit_count'],
                    $row['izin_count'],
                    $row['alpa_count'],
                    $row['valid_days_count'],
                    $row['attendance_percentage'] !== null ? $row['attendance_percentage'] : 'Belum Tersedia',
                    $row['has_data'] ? 'Tersedia' : 'Belum Tersedia',
                    $row['risk_analysis_eligible'] ? 'Ya (SD/SMP/SMA)' : 'Tidak',
                ]);
            }

            fclose($handle);
        }, "rekap-absensi-{$periodType}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
