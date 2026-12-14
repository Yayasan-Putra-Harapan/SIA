<?php

namespace App\Http\Requests\ReportCards;

use App\Enums\PromotionDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReportCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'phase_label' => ['nullable', 'string', 'max:80'],
            'homeroom_teacher_name' => ['nullable', 'string', 'max:150'],
            'homeroom_notes' => ['nullable', 'string', 'max:2000'],
            'homeroom_recommendation' => ['nullable', 'string', 'max:2000'],
            'other_notes' => ['nullable', 'string', 'max:2000'],
            'promotion_status' => ['nullable', 'string', Rule::in(array_column(PromotionDecision::cases(), 'value'))],
            'promotion_note' => ['nullable', 'string', 'max:255'],
            'keep_as_draft' => ['nullable', 'boolean'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
