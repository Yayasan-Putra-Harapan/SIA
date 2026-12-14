<?php

namespace App\Http\Requests\MasterData;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAcademicYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'name' => ['required', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['boolean'],
            'create_default_semesters' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $name = (string) $this->input('name');

                if (preg_match('/^(\d{4})\/(\d{4})$/', $name, $matches) === 1) {
                    if ((int) $matches[2] !== ((int) $matches[1] + 1)) {
                        $validator->errors()->add('name', 'Format tahun ajaran harus berurutan, contoh: 2026/2027.');
                    }
                }

                $unitId = $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null;
                $scopedUnitId = MasterDataScope::resolveNullableUnitIdForAcademicYear($this->user(), $unitId);

                $repo = app(MdmRepository::class);
                $exists = $repo->isLiveMode()
                    ? $repo->academicYears()->contains(fn (AcademicYear $y): bool => trim((string) $y->name) === trim($name)
                        && (($scopedUnitId === null && $y->education_unit_id === null) || (int) $y->education_unit_id === (int) $scopedUnitId))
                    : AcademicYear::query()
                        ->where('name', $name)
                        ->when(
                            $scopedUnitId === null,
                            fn ($query) => $query->whereNull('education_unit_id'),
                            fn ($query) => $query->where('education_unit_id', $scopedUnitId)
                        )
                        ->exists();

                if ($exists) {
                    $validator->errors()->add('name', 'Tahun ajaran tersebut sudah ada pada cakupan unit yang dipilih.');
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
            'name.required' => 'Nama tahun ajaran wajib diisi.',
            'name.regex' => 'Format tahun ajaran harus YYYY/YYYY, contoh: 2026/2027.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ];
    }
}
