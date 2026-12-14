<?php

namespace App\Http\Requests\Ahp;

use App\Models\AhpEvaluator;
use App\Services\AhpCalculationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAhpAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', AhpEvaluator::class) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'evaluator_name' => ['nullable', 'string', 'max:150'],
            'assessment_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_test_data' => ['boolean'],
            'comparisons' => ['required', 'array', 'size:6'],
            'comparisons.*.row_criterion_code' => ['required', Rule::in(AhpCalculationService::CRITERIA_CODES)],
            'comparisons.*.col_criterion_code' => ['required', Rule::in(AhpCalculationService::CRITERIA_CODES)],
            'comparisons.*.preferred_side' => ['required', Rule::in(['left', 'right', 'equal'])],
            'comparisons.*.saaty_scale' => ['required', 'integer', 'min:1', 'max:9'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $seen = [];
                foreach ((array) $this->input('comparisons', []) as $item) {
                    $row = (string) ($item['row_criterion_code'] ?? '');
                    $col = (string) ($item['col_criterion_code'] ?? '');
                    $seen["{$row}_{$col}"] = true;
                }

                foreach (AhpCalculationService::REQUIRED_PAIRS as [$row, $col]) {
                    if (! isset($seen["{$row}_{$col}"])) {
                        $validator->errors()->add(
                            'comparisons',
                            "Pasangan perbandingan {$row} vs {$col} wajib dilengkapi sebelum menghitung AHP."
                        );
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
            'assessment_date.required' => 'Tanggal penilaian wajib diisi.',
            'comparisons.required' => 'Seluruh pasangan perbandingan matriks wajib diisi.',
            'comparisons.size' => 'Matriks 4x4 membutuhkan tepat 6 pasangan perbandingan.',
            'comparisons.*.saaty_scale.min' => 'Skala Saaty minimal adalah 1.',
            'comparisons.*.saaty_scale.max' => 'Skala Saaty maksimal adalah 9.',
        ];
    }
}
