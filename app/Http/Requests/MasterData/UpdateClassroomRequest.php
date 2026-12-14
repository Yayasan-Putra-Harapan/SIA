<?php

namespace App\Http\Requests\MasterData;

use App\Models\Classroom;
use App\Models\Teacher;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateClassroomRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Classroom|null $classroom */
        $classroom = $this->route('classroom');

        return $classroom !== null && ($this->user()?->can('update', $classroom) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'grade_level' => trim((string) $this->input('grade_level')) !== '' ? trim((string) $this->input('grade_level')) : null,
            'homeroom_teacher_id' => $this->filled('homeroom_teacher_id') ? $this->input('homeroom_teacher_id') : null,
        ]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:60'],
            'grade_level' => ['nullable', 'string', 'max:30'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Classroom $classroom */
                $classroom = $this->route('classroom');
                $requestedUnitId = $this->filled('education_unit_id')
                    ? (int) $this->input('education_unit_id')
                    : $classroom->education_unit_id;
                $unitId = MasterDataScope::resolveTargetUnitId($this->user(), $requestedUnitId);
                $yearId = (int) $this->input('academic_year_id');
                $name = trim((string) $this->input('name'));

                $repo = app(MdmRepository::class);
                $exists = $repo->isLiveMode()
                    ? $repo->classrooms()->contains(fn (Classroom $c): bool => (int) $c->id !== (int) $classroom->id
                        && (int) $c->education_unit_id === $unitId
                        && (int) $c->academic_year_id === $yearId
                        && mb_strtolower(trim((string) $c->name)) === mb_strtolower($name))
                    : Classroom::query()
                        ->where('id', '!=', $classroom->id)
                        ->where('education_unit_id', $unitId)
                        ->where('academic_year_id', $yearId)
                        ->where('name', $name)
                        ->whereNull('deleted_at')
                        ->exists();

                if ($exists) {
                    $validator->errors()->add('name', 'Nama kelas sudah ada pada unit dan tahun ajaran ini.');
                }

                if ($this->filled('homeroom_teacher_id')) {
                    $teacherId = (int) $this->input('homeroom_teacher_id');
                    $teacherBelongsToUnit = $repo->isLiveMode()
                        ? (($t = $repo->findTeacher($teacherId)) !== null && (int) $t->education_unit_id === $unitId)
                        : Teacher::query()
                            ->whereKey($teacherId)
                            ->where('education_unit_id', $unitId)
                            ->exists();

                    if (! $teacherBelongsToUnit) {
                        $validator->errors()->add('homeroom_teacher_id', 'Wali kelas harus berasal dari unit pendidikan yang sama.');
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
            'name.required' => 'Nama kelas wajib diisi.',
        ];
    }
}
