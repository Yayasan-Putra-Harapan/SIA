<?php

namespace App\Http\Requests\Alumni;

use App\Enums\TracerQuestionType;
use App\Models\TracerStudyPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTracerStudyPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', TracerStudyPeriod::class) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'target_graduation_years' => ['nullable', 'array'],
            'target_graduation_years.*' => ['digits:4'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['boolean'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.question_text' => ['required', 'string', 'max:255'],
            'questions.*.question_type' => ['required', Rule::in(TracerQuestionType::values())],
            'questions.*.is_required' => ['boolean'],
            'questions.*.category_key' => ['nullable', 'string', 'max:50'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.options.*' => ['string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul periode tracer study wajib diisi.',
            'questions.required' => 'Minimal harus terdapat 1 pertanyaan pada kuesioner.',
            'questions.*.question_text.required' => 'Teks pertanyaan wajib diisi.',
        ];
    }
}
