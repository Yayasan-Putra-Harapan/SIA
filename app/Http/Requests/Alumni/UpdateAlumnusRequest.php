<?php

namespace App\Http\Requests\Alumni;

use App\Enums\UserRole;
use App\Models\Alumnus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAlumnusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Alumnus|null $alumnus */
        $alumnus = $this->route('alumnus');

        return $alumnus !== null && ($this->user()?->can('update', $alumnus) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Alumnus $alumnus */
        $alumnus = $this->route('alumnus');
        $isFoundationAdmin = $this->user()?->hasRole(UserRole::ADMIN_YAYASAN) ?? false;

        return [
            'education_unit_id' => [$isFoundationAdmin ? 'required' : 'nullable', 'integer', 'exists:education_units,id'],
            'full_name' => ['required', 'string', 'max:150'],
            'nis' => ['nullable', 'string', 'max:30'],
            'nisn' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:150', Rule::unique(Alumnus::class, 'email')->ignore($alumnus->id)],
            'entry_year' => ['nullable', 'digits:4'],
            'graduation_year' => ['required', 'digits:4'],
            'last_class_name' => ['nullable', 'string', 'max:80'],
            'education_history' => ['nullable', 'string', 'max:1000'],
            'current_activity' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'institution_name' => ['nullable', 'string', 'max:150'],
            'alumni_status' => ['nullable', Rule::in(['aktif', 'bekerja', 'kuliah', 'wirausaha', 'mencari_kerja', 'lainnya'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'full_name.required' => 'Nama lengkap alumni wajib diisi.',
            'graduation_year.required' => 'Tahun lulus wajib diisi.',
            'graduation_year.digits' => 'Tahun lulus harus 4 digit angka.',
            'email.unique' => 'Email sudah digunakan data alumni lain.',
        ];
    }
}
