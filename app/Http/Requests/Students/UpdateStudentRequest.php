<?php

namespace App\Http\Requests\Students;

use App\Enums\StudentStatus;
use App\Models\Classroom;
use App\Models\Student;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Student|null $student */
        $student = $this->route('student');

        return $student !== null && ($this->user()?->can('update', $student) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $normalizeEmpty = static function (mixed $value): ?string {
            if ($value === null) {
                return null;
            }
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
        };

        $nisn = $normalizeEmpty($this->input('nisn'));
        if ($nisn === '0000000000') {
            $nisn = null;
        }

        $this->merge([
            'nis' => $normalizeEmpty($this->input('nis')),
            'nisn' => $nisn,
            'full_name' => trim((string) $this->input('full_name')),
            'birth_place' => $normalizeEmpty($this->input('birth_place')),
            'birth_date' => $normalizeEmpty($this->input('birth_date')),
            'religion' => $normalizeEmpty($this->input('religion')),
            'address' => $normalizeEmpty($this->input('address')),
            'phone' => $normalizeEmpty($this->input('phone')),
            'email' => ($email = $normalizeEmpty($this->input('email'))) !== null ? strtolower($email) : null,
            'enrolled_at' => $normalizeEmpty($this->input('enrolled_at')),
            'left_at' => $normalizeEmpty($this->input('left_at')),
            'father_name' => $normalizeEmpty($this->input('father_name')),
            'mother_name' => $normalizeEmpty($this->input('mother_name')),
            'guardian_name' => $normalizeEmpty($this->input('guardian_name')),
            'parent_phone' => $normalizeEmpty($this->input('parent_phone')),
            'parent_address' => $normalizeEmpty($this->input('parent_address')),
        ]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Student $student */
        $student = $this->route('student');
        $isLive = app(MdmRepository::class)->isLiveMode();

        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'entry_academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'nis' => [
                $isLive ? 'nullable' : 'required',
                'string',
                'max:30',
                Rule::unique(Student::class, 'nis')->ignore($student->id)->whereNull('deleted_at'),
            ],
            'nisn' => [
                $isLive ? 'required' : 'nullable',
                'string',
                'max:30',
                Rule::unique(Student::class, 'nisn')->ignore($student->id)->whereNull('deleted_at'),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'birth_place' => [$isLive ? 'required' : 'nullable', 'string', 'max:100'],
            'birth_date' => [$isLive ? 'required' : 'nullable', 'date', 'before:today'],
            'religion' => ['nullable', 'string', 'max:40'],
            'address' => [$isLive ? 'required' : 'nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:150',
                Rule::unique(Student::class, 'email')->ignore($student->id)->whereNull('deleted_at'),
            ],
            'status' => ['required', Rule::in(StudentStatus::values())],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'enrolled_at' => ['nullable', 'date'],
            'left_at' => ['nullable', 'date', 'after_or_equal:enrolled_at'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'parent_address' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Student $student */
                $student = $this->route('student');
                $requestedUnitId = $this->filled('education_unit_id')
                    ? (int) $this->input('education_unit_id')
                    : $student->education_unit_id;
                $unitId = MasterDataScope::resolveTargetUnitId($this->user(), $requestedUnitId);

                if ($this->filled('classroom_id')) {
                    $repo = app(MdmRepository::class);
                    $classroomId = (int) $this->input('classroom_id');
                    $classroom = $repo->isLiveMode()
                        ? $repo->findClassroom($classroomId)
                        : Classroom::query()->find($classroomId);

                    if ($classroom !== null && (int) $classroom->education_unit_id !== $unitId) {
                        $validator->errors()->add('classroom_id', 'Kelas yang dipilih tidak berasal dari unit pendidikan yang sama.');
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
            'nis.required' => 'NIS wajib diisi.',
            'nis.unique' => 'NIS sudah terdaftar pada siswa lain.',
            'nisn.required' => 'NISN wajib diisi untuk sinkronisasi dengan MDM.',
            'nisn.unique' => 'NISN sudah terdaftar pada siswa lain.',
            'full_name.required' => 'Nama lengkap siswa wajib diisi.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'birth_place.required' => 'Tempat lahir wajib diisi.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
            'address.required' => 'Alamat siswa wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar pada siswa lain.',
            'left_at.after_or_equal' => 'Tanggal keluar harus sama atau setelah tanggal masuk.',
        ];
    }
}
