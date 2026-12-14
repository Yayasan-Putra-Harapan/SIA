<?php

namespace App\Http\Requests\MasterData;

use App\Enums\UserRole;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Teacher|null $teacher */
        $teacher = $this->route('teacher');

        return $teacher !== null && ($this->user()?->can('update', $teacher) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $nullIfEmpty = static function (mixed $value): ?string {
            if ($value === null) {
                return null;
            }
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
        };

        $this->merge([
            'full_name' => trim((string) $this->input('full_name')),
            'nip' => $nullIfEmpty($this->input('nip')),
            'nuptk' => $nullIfEmpty($this->input('nuptk')),
            'gender' => $nullIfEmpty($this->input('gender')),
            'birth_place' => $nullIfEmpty($this->input('birth_place')),
            'birth_date' => $nullIfEmpty($this->input('birth_date')),
            'address' => $nullIfEmpty($this->input('address')),
            'phone' => $nullIfEmpty($this->input('phone')),
            'email' => ($email = $nullIfEmpty($this->input('email'))) !== null ? strtolower($email) : null,
            'user_id' => $this->filled('user_id') ? $this->input('user_id') : null,
        ]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Teacher $teacher */
        $teacher = $this->route('teacher');

        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique(Teacher::class, 'user_id')->ignore($teacher->id)->whereNull('deleted_at'),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'nip' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique(Teacher::class, 'nip')->ignore($teacher->id)->whereNull('deleted_at'),
            ],
            'nuptk' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique(Teacher::class, 'nuptk')->ignore($teacher->id)->whereNull('deleted_at'),
            ],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'nullable',
                'email',
                'max:150',
                Rule::unique(Teacher::class, 'email')->ignore($teacher->id)->whereNull('deleted_at'),
            ],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Teacher $teacher */
                $teacher = $this->route('teacher');
                $requestedUnitId = $this->filled('education_unit_id')
                    ? (int) $this->input('education_unit_id')
                    : $teacher->education_unit_id;
                MasterDataScope::resolveTargetUnitId($this->user(), $requestedUnitId);

                if ($this->filled('user_id')) {
                    $repo = app(MdmRepository::class);
                    $linkedUserId = (int) $this->input('user_id');
                    $linkedUser = $repo->isLiveMode()
                        ? $repo->findUser($linkedUserId)
                        : User::query()->with('role')->find($linkedUserId);

                    if ($linkedUser !== null && ! $linkedUser->hasRole(UserRole::GURU)) {
                        $validator->errors()->add('user_id', 'Akun pengguna yang ditautkan harus memiliki peran Guru.');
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
            'full_name.required' => 'Nama lengkap guru wajib diisi.',
            'nip.unique' => 'NIP sudah terdaftar pada data guru lain.',
            'nuptk.unique' => 'NUPTK sudah terdaftar pada data guru lain.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar pada data guru lain.',
            'user_id.unique' => 'Akun pengguna ini sudah terhubung dengan guru lain.',
        ];
    }
}
