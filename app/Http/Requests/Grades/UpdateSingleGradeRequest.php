<?php

namespace App\Http\Requests\Grades;

use App\Models\Grade;
use App\Services\AcademicGradeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSingleGradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Grade|null $grade */
        $grade = $this->route('grade');

        return $grade !== null && ($this->user()?->can('update', $grade) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'final_score' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Grade $grade */
                $grade = $this->route('grade');
                /** @var AcademicGradeService $service */
                $service = app(AcademicGradeService::class);
                $scale = $service->resolveScaleForUnit($grade->education_unit_id);

                $score = $this->input('final_score');
                if (is_numeric($score)) {
                    $numericScore = (float) $score;
                    if ($numericScore < $scale['min'] || $numericScore > $scale['max']) {
                        $validator->errors()->add(
                            'final_score',
                            "Nilai harus berada pada rentang {$scale['min']} sampai {$scale['max']}."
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
            'final_score.required' => 'Nilai akhir wajib diisi.',
            'final_score.numeric' => 'Nilai akhir harus berupa angka.',
        ];
    }
}
