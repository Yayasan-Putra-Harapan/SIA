<?php

namespace App\Http\Requests\Alumni;

use App\Models\Alumnus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlumniProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $alumnus = $this->user()?->resolveAlumnus();

        return $alumnus !== null && ($this->user()?->can('update', $alumnus) ?? false);
    }

    /**
     * Alumni hanya diperbolehkan memperbarui informasi kontak, email, alamat, dan pekerjaan.
     * Identitas administratif (NIS/NISN, unit asal, tahun lulus, riwayat pendidikan) tidak boleh diubah sendiri.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $alumnus = $user?->resolveAlumnus();

        return [
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'lowercase',
                'email',
                'max:150',
                Rule::unique(User::class, 'email')->ignore($user?->id),
                Rule::unique(Alumnus::class, 'email')->ignore($alumnus?->id),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'current_activity' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'institution_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh pengguna lain.',
            'phone.max' => 'Nomor telepon maksimal 30 karakter.',
            'current_activity.max' => 'Aktivitas/pekerjaan saat ini maksimal 150 karakter.',
            'address.max' => 'Alamat maksimal 255 karakter.',
        ];
    }
}
