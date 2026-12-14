<?php

namespace App\Http\Requests\Alumni;

use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlumnusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Alumnus::class) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isFoundationAdmin = $this->user()?->hasRole(UserRole::ADMIN_YAYASAN) ?? false;

        return [
            'education_unit_id' => [$isFoundationAdmin ? 'required' : 'nullable', 'integer', 'exists:education_units,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id', Rule::unique(Alumnus::class, 'student_id')],
            'full_name' => ['required', 'string', 'max:150'],
            'nis' => ['nullable', 'string', 'max:30'],
            'nisn' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:150', Rule::unique(Alumnus::class, 'email')],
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

    public function targetUnitId(): int
    {
        return MasterDataScope::resolveTargetUnitId(
            $this->user(),
            $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'education_unit_id.required' => 'Unit pendidikan asal wajib dipilih.',
            'student_id.unique' => 'Siswa ini sudah terdaftar sebagai alumni dan tidak dapat dikonversi ganda.',
            'full_name.required' => 'Nama lengkap alumni wajib diisi.',
            'graduation_year.required' => 'Tahun lulus wajib diisi.',
            'graduation_year.digits' => 'Tahun lulus harus 4 digit angka.',
            'entry_year.digits' => 'Tahun masuk harus 4 digit angka.',
            'email.unique' => 'Email sudah terdaftar pada data alumni lain.',
        ];
    }
}
