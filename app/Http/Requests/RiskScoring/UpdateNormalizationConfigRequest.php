<?php

namespace App\Http\Requests\RiskScoring;

use App\Models\StudentRiskAssessment;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNormalizationConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('configureGlobal', StudentRiskAssessment::class) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'c1_min' => ['required', 'numeric', 'min:0', 'lt:c1_max'],
            'c1_max' => ['required', 'numeric', 'gt:c1_min', 'max:100'],
            'c2_min' => ['required', 'numeric', 'min:0', 'lt:c2_max'],
            'c2_max' => ['required', 'numeric', 'gt:c2_min', 'max:100'],
            'c2_is_research_approved' => ['boolean'],
            'c3_min' => ['required', 'numeric', 'min:0', 'lt:c3_max'],
            'c3_max' => ['required', 'numeric', 'gt:c3_min', 'max:100'],
            'c3_is_research_approved' => ['boolean'],
            'c4_min' => ['required', 'numeric', 'min:0', 'lt:c4_max'],
            'c4_max' => ['required', 'numeric', 'gt:c4_min', 'max:100'],
            'documentation_notes' => ['required', 'string', 'max:1000'],
        ];
    }
}
