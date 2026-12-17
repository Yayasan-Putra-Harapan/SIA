<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\EducationUnit;
use App\Models\SchoolHoliday;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AcademicAttendanceService
{
    public function __construct(
        private readonly ?SiaAttendanceIntegrationService $siaAttendanceService = null
    ) {}

    public function findHoliday(int $educationUnitId, string $date): ?SchoolHoliday
    {
        return SchoolHoliday::query()
            ->whereDate('holiday_date', $date)
            ->where(function (Builder $query) use ($educationUnitId): void {
                $query->where('education_unit_id', $educationUnitId)
                    ->orWhereNull('education_unit_id');
            })
            ->orderByDesc('education_unit_id')
            ->first();
    }

    /**
     * Hitung ringkasan kehadiran siswa untuk periode tertentu:
     * harian | mingguan | bulanan | semester | tahun_ajaran.
     *
     * @param  array<string, mixed>  $periodParams
     * @return array<string, mixed>
     */
    public function calculateStudentSummary(Student $student, string $periodType, array $periodParams = []): array
    {
        if ($this->siaAttendanceService?->isConfigured()) {
            $remoteSummary = $this->siaAttendanceService->fetchStudentSummary($student, $periodType, $periodParams);
            if ($remoteSummary !== null) {
                return $remoteSummary;
            }
        }

        $query = Attendance::query()->where('student_id', $student->id);
        $this->applyPeriodFilter($query, $periodType, $periodParams);

        $records = $query
            ->orderBy('attendance_date')
            ->orderBy('id')
            ->get(['id', 'attendance_date', 'status']);

        return $this->aggregateRecords($records, $student, $periodType, $periodParams);
    }

    /**
     * Persiapan data kriteria kehadiran untuk modul Risk Scoring (berbasis semester).
     *
     * @return array<string, mixed>
     */
    public function calculateStudentSemesterSummary(Student $student, int $academicYearId, int $semesterId): array
    {
        return $this->calculateStudentSummary($student, 'semester', [
            'academic_year_id' => $academicYearId,
            'semester_id' => $semesterId,
        ]);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @param  array<string, mixed>  $params
     */
    public function applyPeriodFilter(Builder $query, string $periodType, array $params): void
    {
        if (! empty($params['academic_year_id'])) {
            $query->where('academic_year_id', (int) $params['academic_year_id']);
        }

        if ($periodType === 'semester' && ! empty($params['semester_id'])) {
            $query->where('semester_id', (int) $params['semester_id']);

            return;
        }

        if ($periodType === 'tahun_ajaran') {
            return;
        }

        $anchorDate = ! empty($params['date']) ? Carbon::parse((string) $params['date']) : now();

        if ($periodType === 'harian') {
            $query->whereDate('attendance_date', $anchorDate->toDateString());
        } elseif ($periodType === 'mingguan') {
            $start = $anchorDate->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $end = $anchorDate->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();
            $query->whereBetween('attendance_date', [$start, $end]);
        } elseif ($periodType === 'bulanan') {
            $month = ! empty($params['month']) ? (string) $params['month'] : $anchorDate->format('Y-m');
            $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $query->whereBetween('attendance_date', [
                $monthStart->toDateString(),
                $monthStart->copy()->endOfMonth()->toDateString(),
            ]);
        }
    }

    /**
     * Deduplikasi per tanggal kalender agar satu hari tidak pernah dihitung lebih dari satu kali.
     *
     * @param  Collection<int, Attendance>  $records
     * @param  array<string, mixed>  $periodParams
     * @return array<string, mixed>
     */
    public function aggregateRecords(
        Collection $records,
        Student $student,
        string $periodType,
        array $periodParams = []
    ): array {
        $distinctByDate = $records->keyBy(
            static fn (Attendance $record): string => $record->attendance_date->format('Y-m-d')
        );

        $hadirCount = $distinctByDate->where('status', AttendanceStatus::HADIR->value)->count();
        $sakitCount = $distinctByDate->where('status', AttendanceStatus::SAKIT->value)->count();
        $izinCount = $distinctByDate->where('status', AttendanceStatus::IZIN->value)->count();
        $alpaCount = $distinctByDate->where('status', AttendanceStatus::ALPA->value)->count();

        $validDaysCount = $distinctByDate->count();
        $absentCount = $sakitCount + $izinCount + $alpaCount;

        // Jika belum ada catatan absensi valid, kembalikan null (bukan 0% yang menyesatkan)
        $attendancePercentage = $validDaysCount > 0
            ? round(($hadirCount / $validDaysCount) * 100, 2)
            : null;

        $student->loadMissing('educationUnit');
        $riskEligible = $student->status === 'aktif'
            && $student->educationUnit !== null
            && EducationUnit::levelSupportsRiskAnalysis($student->educationUnit->level);

        return [
            'hadir_count' => $hadirCount,
            'sakit_count' => $sakitCount,
            'izin_count' => $izinCount,
            'alpa_count' => $alpaCount,
            'absent_count' => $absentCount,
            'valid_days_count' => $validDaysCount,
            'attendance_percentage' => $attendancePercentage,
            'has_data' => $validDaysCount > 0,
            'data_status' => $validDaysCount > 0 ? 'available' : 'unavailable',
            'period_type' => $periodType,
            'period_params' => $periodParams,
            'risk_analysis_eligible' => $riskEligible,
        ];
    }
}
