<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\MasterData\MdmRepository;
use Illuminate\Support\Collection;

class ScheduleService
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}
    /**
     * Format satu baris jadwal untuk tampilan frontend/API.
     *
     * @return array<string, mixed>
     */
    public function formatItem(ClassSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'education_unit_id' => $schedule->education_unit_id,
            'unit_code' => $schedule->educationUnit?->code ?? '-',
            'unit_name' => $schedule->educationUnit?->name ?? '-',
            'academic_year_id' => $schedule->academic_year_id,
            'academic_year_name' => $schedule->academicYear?->name ?? '-',
            'semester_id' => $schedule->semester_id,
            'semester_name' => $schedule->semester?->name ?? '-',
            'classroom_id' => $schedule->classroom_id,
            'classroom_name' => $schedule->classroom?->name ?? '-',
            'subject_id' => $schedule->subject_id,
            'subject_code' => $schedule->subject?->code ?? '-',
            'subject_name' => $schedule->subject?->name ?? '-',
            'teacher_id' => $schedule->teacher_id,
            'teacher_name' => $schedule->teacher?->full_name ?? 'Belum Ditentukan',
            'day_of_week' => (int) $schedule->day_of_week,
            'day_label' => $schedule->dayLabel(),
            'start_time' => substr((string) $schedule->start_time, 0, 5),
            'end_time' => substr((string) $schedule->end_time, 0, 5),
            'room' => $schedule->room,
            'notes' => $schedule->notes,
            'is_active' => (bool) $schedule->is_active,
        ];
    }

    /**
     * Ambil jadwal Senin–Sabtu milik kelas siswa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forSiswa(?Student $student): array
    {
        if ($student === null || $student->classroom_id === null) {
            return [];
        }

        $activeYearId = $this->resolveActiveYearId($student->education_unit_id);

        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->schedules()
                ->filter(fn (ClassSchedule $s): bool => (int) $s->classroom_id === (int) $student->classroom_id
                    && (bool) $s->is_active
                    && ($activeYearId === null || (int) $s->academic_year_id === $activeYearId))
                ->sortBy(fn (ClassSchedule $s): string => sprintf('%02d-%s', (int) $s->day_of_week, (string) $s->start_time))
                ->map(fn (ClassSchedule $s): array => $this->formatItem($s))
                ->values()
                ->all();
        }

        return ClassSchedule::query()
            ->with([
                'educationUnit:id,code,name',
                'academicYear:id,name',
                'semester:id,name',
                'classroom:id,name',
                'subject:id,code,name',
                'teacher:id,full_name',
            ])
            ->where('classroom_id', $student->classroom_id)
            ->where('is_active', true)
            ->when($activeYearId !== null, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassSchedule $s): array => $this->formatItem($s))
            ->values()
            ->all();
    }

    /**
     * Ambil jadwal mengajar Senin–Sabtu khusus untuk Guru.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forGuru(?Teacher $teacher): array
    {
        if ($teacher === null) {
            return [];
        }

        $activeYearId = $this->resolveActiveYearId($teacher->education_unit_id);

        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->schedules()
                ->filter(fn (ClassSchedule $s): bool => (int) $s->teacher_id === (int) $teacher->id
                    && (bool) $s->is_active
                    && ($activeYearId === null || (int) $s->academic_year_id === $activeYearId))
                ->sortBy(fn (ClassSchedule $s): string => sprintf('%02d-%s', (int) $s->day_of_week, (string) $s->start_time))
                ->map(fn (ClassSchedule $s): array => $this->formatItem($s))
                ->values()
                ->all();
        }

        return ClassSchedule::query()
            ->with([
                'educationUnit:id,code,name',
                'academicYear:id,name',
                'semester:id,name',
                'classroom:id,name',
                'subject:id,code,name',
                'teacher:id,full_name',
            ])
            ->where('teacher_id', $teacher->id)
            ->where('is_active', true)
            ->when($activeYearId !== null, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassSchedule $s): array => $this->formatItem($s))
            ->values()
            ->all();
    }

    /**
     * Cek bentrok jam pelajaran pada kelas atau guru di hari yang sama.
     */
    public function detectConflict(
        int $academicYearId,
        int $classroomId,
        ?int $teacherId,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        ?int $ignoreId = null
    ): ?string {
        $startNorm = strlen($startTime) === 5 ? $startTime . ':00' : $startTime;
        $endNorm = strlen($endTime) === 5 ? $endTime . ':00' : $endTime;

        if ($this->mdmRepository->isLiveMode()) {
            $schedules = $this->mdmRepository->schedules()
                ->filter(fn (ClassSchedule $s): bool => (bool) $s->is_active
                    && (int) $s->academic_year_id === $academicYearId
                    && (int) $s->day_of_week === $dayOfWeek
                    && ($ignoreId === null || (int) $s->id !== $ignoreId)
                    && (string) $s->start_time < $endNorm
                    && (string) $s->end_time > $startNorm);

            $classroomConflict = $schedules->firstWhere('classroom_id', $classroomId);
            if ($classroomConflict !== null) {
                return sprintf(
                    'Jadwal kelas bentrok pada hari %s (%s–%s) dengan mapel %s.',
                    $classroomConflict->dayLabel(),
                    substr((string) $classroomConflict->start_time, 0, 5),
                    substr((string) $classroomConflict->end_time, 0, 5),
                    $classroomConflict->subject?->name ?? '-'
                );
            }

            if ($teacherId !== null) {
                $teacherConflict = $schedules->firstWhere('teacher_id', $teacherId);
                if ($teacherConflict !== null) {
                    return sprintf(
                        'Guru sudah terjadwal mengajar di %s pada hari %s (%s–%s).',
                        $teacherConflict->classroom?->name ?? '-',
                        $teacherConflict->dayLabel(),
                        substr((string) $teacherConflict->start_time, 0, 5),
                        substr((string) $teacherConflict->end_time, 0, 5)
                    );
                }
            }

            return null;
        }

        $classroomConflict = ClassSchedule::query()
            ->with('subject:id,name')
            ->where('academic_year_id', $academicYearId)
            ->where('classroom_id', $classroomId)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('start_time', '<', $endNorm)
            ->where('end_time', '>', $startNorm)
            ->first();

        if ($classroomConflict !== null) {
            return sprintf(
                'Jadwal kelas bentrok pada hari %s (%s–%s) dengan mapel %s.',
                $classroomConflict->dayLabel(),
                substr((string) $classroomConflict->start_time, 0, 5),
                substr((string) $classroomConflict->end_time, 0, 5),
                $classroomConflict->subject?->name ?? '-'
            );
        }

        if ($teacherId !== null) {
            $teacherConflict = ClassSchedule::query()
                ->with('classroom:id,name')
                ->where('academic_year_id', $academicYearId)
                ->where('teacher_id', $teacherId)
                ->where('day_of_week', $dayOfWeek)
                ->where('is_active', true)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->where('start_time', '<', $endNorm)
                ->where('end_time', '>', $startNorm)
                ->first();

            if ($teacherConflict !== null) {
                return sprintf(
                    'Guru sudah terjadwal mengajar di %s pada hari %s (%s–%s).',
                    $teacherConflict->classroom?->name ?? '-',
                    $teacherConflict->dayLabel(),
                    substr((string) $teacherConflict->start_time, 0, 5),
                    substr((string) $teacherConflict->end_time, 0, 5)
                );
            }
        }

        return null;
    }

    private function resolveActiveYearId(?int $unitId): ?int
    {
        if ($this->mdmRepository->isLiveMode()) {
            return $this->mdmRepository->activeAcademicYear()?->id;
        }

        return AcademicYear::query()
            ->when(
                $unitId !== null,
                fn ($q) => $q->where(function ($sub) use ($unitId): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $unitId);
                })
            )
            ->orderByDesc('is_active')
            ->orderByDesc('name')
            ->value('id');
    }
}
