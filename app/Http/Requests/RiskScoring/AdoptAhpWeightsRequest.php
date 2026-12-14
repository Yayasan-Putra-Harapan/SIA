<?php

namespace App\Http\Requests\RiskScoring;

use App\Models\AhpAssessment;
use App\Models\StudentRiskAssessment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AdoptAhpWeightsRequest extends FormRequest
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
            'combination_method' => ['required', Rule::in(['single_evaluator', 'geometric_mean', 'arithmetic_mean'])],
            'assessment_ids' => ['required', 'array', 'min:1'],
            'assessment_ids.*' => ['required', 'integer', 'exists:ahp_assessments,id'],
            'methodology_notes' => ['required', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $ids = array_unique(array_map('intval', (array) $this->input('assessment_ids', [])));
                $assessments = AhpAssessment::query()->whereIn('id', $ids)->get();

                foreach ($assessments as $assess) {
                    if (! $assess->is_consistent) {
                        $validator->errors()->add(
                            'assessment_ids',
                            "Penilaian AHP #{$assess->id} tidak konsisten (CR = {$assess->consistency_ratio} > 0,10) dan dilarang digunakan untuk Risk Scoring."
                        );
                    }
                    if ($assess->is_test_data) {
                        $validator->errors()->add(
                            'assessment_ids',
                            "Penilaian AHP #{$assess->id} bertanda Data Uji dan tidak boleh disahkan sebagai bobot final penelitian."
                        );
                    }
                }
            },
        ];
    }
}
