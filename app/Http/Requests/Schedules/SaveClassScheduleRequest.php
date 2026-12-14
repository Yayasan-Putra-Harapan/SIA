<?php

namespace App\Http\Requests\Schedules;

use App\Enums\UserRole;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\Subject;
use App\Services\MasterData\MdmRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveClassScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        /** @var ClassSchedule|null $schedule */
        $schedule = $this->route('schedule');

        if ($schedule !== null) {
            return $user->can('update', $schedule);
        }

        return $user->can('create', ClassSchedule::class);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'education_unit_id' => ['required', 'integer', 'exists:education_units,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'day_of_week' => ['required', 'integer', Rule::in([1, 2, 3, 4, 5, 6])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'room' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();
                $unitId = (int) $this->input('education_unit_id');

                if ($user !== null && $user->hasRole(UserRole::ADMIN_SEKOLAH) && (int) $user->education_unit_id !== $unitId) {
                    $validator->errors()->add('education_unit_id', 'Admin Sekolah hanya dapat mengelola jadwal di unitnya sendiri.');
                }

                $repo = app(MdmRepository::class);
                $classroomId = (int) $this->input('classroom_id');
                $subjectId = (int) $this->input('subject_id');

                $classroom = $repo->isLiveMode()
                    ? $repo->findClassroom($classroomId)
                    : Classroom::query()->find($classroomId);
                if ($classroom === null || (int) $classroom->education_unit_id !== $unitId) {
                    $validator->errors()->add('classroom_id', 'Kelas tidak sesuai dengan unit pendidikan yang dipilih.');
                }

                $subject = $repo->isLiveMode()
                    ? $repo->findSubject($subjectId)
                    : Subject::query()->find($subjectId);
                if ($subject === null || (int) $subject->education_unit_id !== $unitId) {
                    $validator->errors()->add('subject_id', 'Mata pelajaran tidak sesuai dengan unit pendidikan yang dipilih.');
                }
            },
        ];
    }
}
