<?php

namespace App\Http\Requests\MasterData;

use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;

class UpsertSubjectKkmRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Subject|null $subject */
        $subject = $this->route('subject');

        return $subject !== null && ($this->user()?->can('update', $subject) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'kkm' => ['required', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'kkm.required' => 'Nilai KKM wajib diisi.',
            'kkm.numeric' => 'Nilai KKM harus berupa angka.',
            'kkm.min' => 'Nilai KKM minimal 0.',
            'kkm.max' => 'Nilai KKM maksimal 100.',
        ];
    }
}
