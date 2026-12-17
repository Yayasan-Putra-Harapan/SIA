<?php

namespace App\Http\Requests\Alumni;

use App\Enums\TracerQuestionType;
use App\Models\TracerStudyPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitTracerStudyResponseRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var TracerStudyPeriod|null $period */
        $period = $this->route('period');

        return $period !== null && ($this->user()?->can('fill', $period) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'answers' => ['nullable', 'array'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var TracerStudyPeriod $period */
                $period = $this->route('period');
                $alumnus = $this->user()?->resolveAlumnus();

                if ($alumnus === null) {
                    return;
                }

                $existingResponse = $period->responses()
                    ->where('alumnus_id', $alumnus->id)
                    ->first();

                if (
                    $existingResponse !== null
                    && $existingResponse->status === 'submitted'
                    && ! $existingResponse->allow_revision
                ) {
                    $validator->errors()->add('action', 'Anda sudah mengirimkan jawaban final untuk periode tracer study ini.');

                    return;
                }

                if ($this->input('action') === 'submit') {
                    $answers = (array) $this->input('answers', []);
                    $period->loadMissing('questions');

                    foreach ($period->questions as $question) {
                        if (! $question->is_required) {
                            continue;
                        }

                        $val = $answers[$question->id] ?? null;
                        $empty = $val === null
                            || (is_string($val) && trim($val) === '')
                            || (is_array($val) && count(array_filter($val, fn ($v) => trim((string) $v) !== '')) === 0);

                        if ($empty) {
                            $validator->errors()->add(
                                "answers.{$question->id}",
                                "Pertanyaan wajib diisi: {$question->question_text}"
                            );
                        }

                        if ($question->question_type === TracerQuestionType::RATING_SCALE->value && ! $empty) {
                            $num = (int) $val;
                            if ($num < 1 || $num > 5) {
                                $validator->errors()->add("answers.{$question->id}", 'Nilai skala harus antara 1 sampai 5.');
                            }
                        }
                    }
                }
            },
        ];
    }
}
