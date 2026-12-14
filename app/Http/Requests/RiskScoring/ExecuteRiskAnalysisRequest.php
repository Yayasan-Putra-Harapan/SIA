<?php

namespace App\Http\Requests\RiskScoring;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Services\MasterData\MdmRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ExecuteRiskAnalysisRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $repo = app(MdmRepository::class);
        $isLive = $repo->isLiveMode();
        $scope = (string) $this->input('scope_type');
        $unitId = $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null;
        $classroomId = $this->filled('classroom_id') ? (int) $this->input('classroom_id') : null;

        if ($classroomId !== null && $unitId === null) {
            $unitId = $isLive
                ? $repo->findClassroom($classroomId)?->education_unit_id
                : Classroom::query()->whereKey($classroomId)->value('education_unit_id');
        }

        if ($this->filled('student_id')) {
            $student = $isLive
                ? $repo->findStudent((int) $this->input('student_id'))
                : Student::query()->find((int) $this->input('student_id'));
            if ($student !== null) {
                $unitId ??= $student->education_unit_id;
                $classroomId ??= $student->classroom_id;
            }
        }

        if ($user->hasRole(UserRole::GURU)) {
            if (in_array($scope, ['foundation', 'unit'], true)) {
                return false;
            }

            if (in_array($scope, ['classroom', 'student'], true) && $classroomId === null) {
                return false;
            }

            return $user->can('runAnalysis', [StudentRiskAssessment::class, $unitId, $classroomId]);
        }

        return $user->can('runAnalysis', [StudentRiskAssessment::class, $unitId, $classroomId]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'scope_type' => ['required', Rule::in(['student', 'classroom', 'unit', 'foundation', 'teacher_assigned'])],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'previous_semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'is_test_data' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $repo = app(MdmRepository::class);
                if ($repo->isLiveMode()) {
                    $sem = $repo->findSemester((int) $this->input('semester_id'));
                    $semester = $sem !== null && (int) $sem->academic_year_id === (int) $this->input('academic_year_id');
                } else {
                    $semester = Semester::query()
                        ->whereKey((int) $this->input('semester_id'))
                        ->where('academic_year_id', (int) $this->input('academic_year_id'))
                        ->exists();
                }

                if (! $semester) {
                    $validator->errors()->add('semester_id', 'Semester tidak terhubung dengan tahun ajaran yang dipilih.');
                }

                $scope = (string) $this->input('scope_type');
                if ($scope === 'student' && ! $this->filled('student_id')) {
                    $validator->errors()->add('student_id', 'Siswa wajib dipilih untuk analisis individu.');
                } elseif ($scope === 'classroom' && ! $this->filled('classroom_id')) {
                    $validator->errors()->add('classroom_id', 'Kelas wajib dipilih untuk analisis per kelas.');
                } elseif (
                    $scope === 'unit'
                    && $this->user()?->hasRole(UserRole::ADMIN_YAYASAN)
                    && ! $this->filled('education_unit_id')
                ) {
                    $validator->errors()->add('education_unit_id', 'Jenjang / Unit pendidikan (SD, SMP, atau SMA) wajib dipilih.');
                } elseif (
                    $scope === 'teacher_assigned'
                    && ! $this->user()?->hasRole(UserRole::GURU)
                ) {
                    $validator->errors()->add('scope_type', 'Cakupan kelas ampuan hanya berlaku untuk akun Guru.');
                }
            },
        ];
    }
}
