<?php

namespace App\Http\Requests\Alumni;

use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class ManageAlumniAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Alumnus|null $alumnus */
        $alumnus = $this->route('alumnus');

        return $alumnus !== null && ($this->user()?->can('manageAccount', $alumnus) ?? false);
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
                'user_id' => ['required', 'integer', 'exists:users,id', Rule::unique(Alumnus::class, 'user_id')],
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
                /** @var Alumnus $alumnus */
                $alumnus = $this->route('alumnus');

                if ($alumnus->user_id !== null) {
                    $validator->errors()->add('mode', 'Data alumni ini sudah memiliki akun login yang terhubung.');
                }

                if ($this->input('mode') === 'link' && $this->filled('user_id')) {
                    $linkedUser = User::query()->with('role')->find((int) $this->input('user_id'));

                    if ($linkedUser !== null && ! $linkedUser->hasRole(UserRole::ALUMNI)) {
                        $validator->errors()->add('user_id', 'Akun yang ditautkan harus memiliki peran Alumni.');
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
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
            'username.unique' => 'Username sudah dipakai oleh pengguna lain.',
            'email.required' => 'Email wajib diisi.',
            'email.unique' => 'Email sudah dipakai oleh pengguna lain.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ];
    }
}
