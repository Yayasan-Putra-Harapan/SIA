<?php

namespace App\Http\Requests\Grades;

use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Semester;
use App\Models\Student;
use App\Services\AcademicGradeService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveBulkGradesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->can('manageForAssignment', [
            Grade::class,
            (int) $this->input('classroom_id'),
            (int) $this->input('subject_id'),
        ]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'reason' => ['nullable', 'string', 'max:255'],
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'grades.*.final_score' => ['required', 'numeric'],
            'grades.*.component_scores' => ['nullable', 'array'],
            'grades.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $yearId = (int) $this->input('academic_year_id');
                $semesterId = (int) $this->input('semester_id');
                $classroomId = (int) $this->input('classroom_id');

                $repo = app(MdmRepository::class);
                $isLive = $repo->isLiveMode();

                if ($isLive) {
                    $sem = $repo->findSemester($semesterId);
                    $semesterMatchesYear = $sem !== null && (int) $sem->academic_year_id === $yearId;
                    $classroom = $repo->findClassroom($classroomId);
                } else {
                    $semesterMatchesYear = Semester::query()
                        ->whereKey($semesterId)
                        ->where('academic_year_id', $yearId)
                        ->exists();
                    $classroom = Classroom::query()->find($classroomId);
                }

                if (! $semesterMatchesYear) {
                    $validator->errors()->add('semester_id', 'Semester tidak terhubung dengan tahun ajaran yang dipilih.');
                }

                if ($classroom === null) {
                    return;
                }

                /** @var AcademicGradeService $service */
                $service = app(AcademicGradeService::class);
                $scale = $service->resolveScaleForUnit($classroom->education_unit_id);

                $classroomStudentIds = $isLive
                    ? $repo->students()->where('classroom_id', $classroomId)->pluck('id')->flip()
                    : Student::query()->where('classroom_id', $classroomId)->pluck('id')->flip();

                foreach ((array) $this->input('grades', []) as $index => $entry) {
                    $studentId = (int) ($entry['student_id'] ?? 0);
                    if (! $classroomStudentIds->has($studentId)) {
                        $validator->errors()->add(
                            "grades.{$index}.student_id",
                            'Siswa tidak terdaftar pada kelas yang dipilih.'
                        );
                    }

                    $score = $entry['final_score'] ?? null;
                    if (is_numeric($score)) {
                        $numericScore = (float) $score;
                        if ($numericScore < $scale['min'] || $numericScore > $scale['max']) {
                            $validator->errors()->add(
                                "grades.{$index}.final_score",
                                "Nilai harus berada pada rentang {$scale['min']} sampai {$scale['max']}."
                            );
                        }
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'semester_id.required' => 'Semester wajib dipilih.',
            'classroom_id.required' => 'Kelas wajib dipilih.',
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'grades.required' => 'Minimal satu nilai siswa harus diisi.',
            'grades.*.final_score.required' => 'Nilai akhir wajib diisi.',
            'grades.*.final_score.numeric' => 'Nilai akhir harus berupa angka.',
        ];
    }
}
