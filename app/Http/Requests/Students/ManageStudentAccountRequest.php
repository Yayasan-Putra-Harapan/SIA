<?php

namespace App\Http\Requests\Students;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class ManageStudentAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Student|null $student */
        $student = $this->route('student');

        return $student !== null && ($this->user()?->can('manageAccount', $student) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mode = (string) $this->input('mode', 'create');

        if ($mode === 'link') {
            return [
                'mode' => ['required', Rule::in(['create', 'link'])],
                'user_id' => ['required', 'integer', 'exists:users,id', Rule::unique(Student::class, 'user_id')],
            ];
        }

        return [
            'mode' => ['required', Rule::in(['create', 'link'])],
            'username' => [
                'required',
                'string',
                'max:60',
                'regex:/^[a-zA-Z0-9._-]+$/',
                Rule::unique(User::class, 'username'),
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Student $student */
                $student = $this->route('student');

                if ($student->user_id !== null) {
                    $validator->errors()->add('mode', 'Data siswa ini sudah memiliki akun login yang terhubung.');
                }

                if ($this->input('mode') === 'link' && $this->filled('user_id')) {
                    $linkedUser = User::query()->with('role')->find((int) $this->input('user_id'));

                    if ($linkedUser !== null && ! $linkedUser->hasRole(UserRole::SISWA)) {
                        $validator->errors()->add('user_id', 'Akun yang ditautkan harus memiliki peran Siswa.');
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
            'username.required' => 'Username wajib diisi.',
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'username.unique' => 'Username sudah digunakan.',
            'email.required' => 'Alamat email wajib diisi untuk mekanisme akun dan reset password.',
            'email.unique' => 'Alamat email sudah terdaftar.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'user_id.unique' => 'Akun siswa ini sudah terhubung dengan data siswa lain.',
        ];
    }
}
