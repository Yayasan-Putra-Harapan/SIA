<?php

namespace App\Http\Requests\Grades;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTeacherAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'is_homeroom' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $repo = app(MdmRepository::class);
                $teacherId = (int) $this->input('teacher_id');
                $classroomId = (int) $this->input('classroom_id');
                $subjectId = (int) $this->input('subject_id');

                $teacher = $repo->isLiveMode() ? $repo->findTeacher($teacherId) : Teacher::query()->find($teacherId);
                $classroom = $repo->isLiveMode() ? $repo->findClassroom($classroomId) : Classroom::query()->find($classroomId);
                $subject = $repo->isLiveMode() ? $repo->findSubject($subjectId) : Subject::query()->find($subjectId);

                if ($teacher === null || $classroom === null || $subject === null) {
                    return;
                }

                MasterDataScope::resolveTargetUnitId($this->user(), $classroom->education_unit_id);

                if (
                    (int) $teacher->education_unit_id !== (int) $classroom->education_unit_id
                    || (int) $subject->education_unit_id !== (int) $classroom->education_unit_id
                ) {
                    $validator->errors()->add('classroom_id', 'Guru, kelas, dan mata pelajaran harus berada pada unit pendidikan yang sama.');
                }

                $exists = $repo->isLiveMode()
                    ? $repo->teacherAssignments()->contains(fn (TeacherAssignment $a): bool => (int) $a->teacher_id === $teacher->id
                        && (int) $a->classroom_id === $classroom->id
                        && (int) $a->subject_id === $subject->id)
                    : TeacherAssignment::query()
                        ->where('teacher_id', $teacher->id)
                        ->where('classroom_id', $classroom->id)
                        ->where('subject_id', $subject->id)
                        ->exists();

                if ($exists) {
                    $validator->errors()->add('subject_id', 'Penugasan guru untuk kelas dan mata pelajaran ini sudah ada.');
                }
            },
        ];
    }
}
