<?php

namespace App\Http\Requests\Attendance;

use App\Enums\UserRole;
use App\Models\SchoolHoliday;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSchoolHolidayRequest extends FormRequest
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
            'holiday_date' => ['required', 'date'],
            'type' => ['required', Rule::in(['libur_nasional', 'libur_sekolah', 'kegiatan_non_akademik'])],
            'title' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $unitId = $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null;
                $scopedUnitId = MasterDataScope::resolveNullableUnitIdForAcademicYear($this->user(), $unitId);
                $date = (string) $this->input('holiday_date');

                if ($date !== '') {
                    $exists = SchoolHoliday::query()
                        ->whereDate('holiday_date', $date)
                        ->when(
                            $scopedUnitId === null,
                            fn ($q) => $q->whereNull('education_unit_id'),
                            fn ($q) => $q->where('education_unit_id', $scopedUnitId)
                        )
                        ->exists();

                    if ($exists) {
                        $validator->errors()->add('holiday_date', 'Tanggal ini sudah tercatat pada kalender libur cakupan yang dipilih.');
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
            'holiday_date.required' => 'Tanggal wajib diisi.',
            'type.required' => 'Jenis hari libur/kegiatan wajib dipilih.',
            'title.required' => 'Keterangan/nama hari libur wajib diisi.',
        ];
    }
}
