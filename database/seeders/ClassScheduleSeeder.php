<?php

namespace Database\Seeders;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Database\Seeder;

class ClassScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $activeYear = AcademicYear::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first()
            ?? AcademicYear::query()->orderByDesc('id')->first();

        if ($activeYear === null) {
            return;
        }

        $activeSemester = Semester::query()
            ->where('academic_year_id', $activeYear->id)
            ->where('is_active', true)
            ->first()
            ?? Semester::query()->where('academic_year_id', $activeYear->id)->first();

        $slotsByDay = [
            1 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30'], ['11:30', '12:45']],
            2 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30'], ['11:30', '12:45']],
            3 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30'], ['11:30', '12:45']],
            4 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30'], ['11:30', '12:45']],
            5 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30']],
            6 => [['07:15', '08:30'], ['08:30', '09:45'], ['10:15', '11:30']],
        ];

        $classrooms = Classroom::query()
            ->with(['educationUnit:id,code', 'homeroomTeacher:id,full_name'])
            ->where('is_active', true)
            ->where('academic_year_id', $activeYear->id)
            ->where(function ($q): void {
                $q->whereHas('students', fn ($sq) => $sq->where('status', StudentStatus::AKTIF->value))
                    ->orWhereHas('teacherAssignments');
            })
            ->orderBy('education_unit_id')
            ->orderBy('name')
            ->get();

        // Track busy teacher slots: "teacherId_day_start" => true
        $busyTeachers = [];
        foreach (ClassSchedule::query()->where('academic_year_id', $activeYear->id)->whereNotNull('teacher_id')->get() as $existing) {
            $busyTeachers[$existing->teacher_id . '_' . $existing->day_of_week . '_' . substr((string) $existing->start_time, 0, 5)] = true;
        }

        foreach ($classrooms as $classroom) {
            // Jangan timpa jika kelas sudah punya jadwal pada tahun ajaran ini
            if (ClassSchedule::query()->where('classroom_id', $classroom->id)->where('academic_year_id', $activeYear->id)->exists()) {
                continue;
            }

            $assignments = TeacherAssignment::query()
                ->where('classroom_id', $classroom->id)
                ->with(['subject:id,name', 'teacher:id,full_name'])
                ->get()
                ->map(fn (TeacherAssignment $ta): array => [
                    'subject_id' => (int) $ta->subject_id,
                    'teacher_id' => (int) $ta->teacher_id,
                ])
                ->values()
                ->all();

            if ($assignments === []) {
                $unitSubjects = Subject::query()
                    ->where('education_unit_id', $classroom->education_unit_id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get();

                if ($unitSubjects->isEmpty()) {
                    continue;
                }

                $assignments = $unitSubjects->map(fn (Subject $s): array => [
                    'subject_id' => (int) $s->id,
                    'teacher_id' => $classroom->homeroom_teacher_id ? (int) $classroom->homeroom_teacher_id : null,
                ])->all();
            }

            $poolCount = count($assignments);
            $cursor = 0;

            foreach ($slotsByDay as $day => $slots) {
                foreach ($slots as [$start, $end]) {
                    $picked = null;

                    for ($attempt = 0; $attempt < $poolCount; $attempt++) {
                        $cand = $assignments[($cursor + $attempt) % $poolCount];
                        $tId = $cand['teacher_id'];
                        $slotKey = $tId ? "{$tId}_{$day}_{$start}" : null;

                        if ($slotKey === null || ! isset($busyTeachers[$slotKey])) {
                            $picked = $cand;
                            if ($slotKey !== null) {
                                $busyTeachers[$slotKey] = true;
                            }
                            $cursor = ($cursor + $attempt + 1) % $poolCount;
                            break;
                        }
                    }

                    // Jika semua guru pengampu bentrok, cari guru lain di unit yang sama yang sedang kosong di jam ini
                    if ($picked === null) {
                        $cand = $assignments[$cursor % $poolCount];
                        $fallbackTeacherId = Teacher::query()
                            ->where('education_unit_id', $classroom->education_unit_id)
                            ->where('is_active', true)
                            ->pluck('id')
                            ->first(fn ($tid) => ! isset($busyTeachers["{$tid}_{$day}_{$start}"]));

                        if ($fallbackTeacherId !== null) {
                            $busyTeachers["{$fallbackTeacherId}_{$day}_{$start}"] = true;
                        }

                        $picked = [
                            'subject_id' => $cand['subject_id'],
                            'teacher_id' => $fallbackTeacherId ? (int) $fallbackTeacherId : null,
                        ];
                        $cursor = ($cursor + 1) % $poolCount;
                    }

                    ClassSchedule::create([
                        'education_unit_id' => $classroom->education_unit_id,
                        'academic_year_id' => $activeYear->id,
                        'semester_id' => $activeSemester?->id,
                        'classroom_id' => $classroom->id,
                        'subject_id' => $picked['subject_id'],
                        'teacher_id' => $picked['teacher_id'],
                        'day_of_week' => $day,
                        'start_time' => $start . ':00',
                        'end_time' => $end . ':00',
                        'room' => 'Ruang ' . preg_replace('/\s*-.*$/', '', $classroom->name),
                        'is_active' => true,
                    ]);
                }
            }
        }
    }
}
