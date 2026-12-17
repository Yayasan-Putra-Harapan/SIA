<?php

namespace App\Services;

use App\Enums\TracerQuestionType;
use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyQuestion;
use App\Models\TracerStudyResponse;
use App\Models\User;

class TracerStudyReportService
{
    /**
     * Bangun ringkasan rekap tracer study sesuai cakupan hak akses pengguna.
     * Tidak pernah membuat hasil survei palsu atau mengisi jawaban otomatis.
     *
     * @return array<string, mixed>
     */
    public function buildPeriodReport(TracerStudyPeriod $period, User $viewer, ?int $unitFilter = null): array
    {
        $period->loadMissing(['educationUnit:id,code,name', 'questions.options']);

        $scopedUnitId = $viewer->hasRole(UserRole::ADMIN_SEKOLAH)
            ? ($viewer->education_unit_id ?? 0)
            : $unitFilter;

        if (
            $period->education_unit_id !== null
            && $scopedUnitId !== null
            && (int) $period->education_unit_id !== (int) $scopedUnitId
        ) {
            $scopedUnitId = 0; // luar cakupan unit periode
        }

        $targetQuery = Alumnus::query()->select(['id', 'education_unit_id', 'graduation_year']);

        if ($period->education_unit_id !== null) {
            $targetQuery->where('education_unit_id', $period->education_unit_id);
        } elseif ($scopedUnitId !== null) {
            $targetQuery->where('education_unit_id', $scopedUnitId);
        }

        $targetYears = $period->target_graduation_years;
        if (is_array($targetYears) && count($targetYears) > 0) {
            $targetQuery->whereIn('graduation_year', array_map('strval', $targetYears));
        }

        $targetAlumniIds = $targetQuery->pluck('id')->all();
        $targetCount = count($targetAlumniIds);

        $responses = TracerStudyResponse::query()
            ->with([
                'alumnus:id,education_unit_id,full_name,nis,graduation_year,current_activity',
                'alumnus.educationUnit:id,code,name',
                'answers',
            ])
            ->where('tracer_study_period_id', $period->id)
            ->when(
                $scopedUnitId !== null,
                fn ($q) => $q->whereHas('alumnus', fn ($aq) => $aq->where('education_unit_id', $scopedUnitId))
            )
            ->orderByDesc('submitted_at')
            ->get();

        $submittedResponses = $responses->where('status', 'submitted')->values();
        $draftCount = $responses->where('status', 'draft')->count();
        $submittedCount = $submittedResponses->count();
        $notFilledCount = max(0, $targetCount - $submittedCount);
        $responseRate = $targetCount > 0 ? round(($submittedCount / $targetCount) * 100, 2) : null;

        $allSubmittedAnswers = $submittedResponses->flatMap(fn (TracerStudyResponse $r) => $r->answers);

        $questionSummaries = $period->questions->map(function (TracerStudyQuestion $question) use ($allSubmittedAnswers): array {
            $answersForQuestion = $allSubmittedAnswers->where('tracer_study_question_id', $question->id);
            $answeredCount = $answersForQuestion->count();

            $distribution = [];
            $averageScore = null;
            $sampleTexts = [];

            if (in_array($question->question_type, [
                TracerQuestionType::SINGLE_CHOICE->value,
                TracerQuestionType::MULTIPLE_CHOICE->value,
            ], true)) {
                $counts = [];
                foreach ($question->options as $opt) {
                    $counts[$opt->value] = [
                        'label' => $opt->label,
                        'value' => $opt->value,
                        'count' => 0,
                    ];
                }

                foreach ($answersForQuestion as $ans) {
                    $values = $question->question_type === TracerQuestionType::MULTIPLE_CHOICE->value
                        ? (is_array($ans->answer_json) ? $ans->answer_json : [])
                        : ($ans->answer_text !== null && $ans->answer_text !== '' ? [$ans->answer_text] : []);

                    foreach ($values as $val) {
                        $key = (string) $val;
                        if (! isset($counts[$key])) {
                            $counts[$key] = ['label' => $key, 'value' => $key, 'count' => 0];
                        }
                        $counts[$key]['count']++;
                    }
                }

                $distribution = array_values(array_map(function (array $item) use ($answeredCount): array {
                    $item['percentage'] = $answeredCount > 0 ? round(($item['count'] / $answeredCount) * 100, 1) : 0;

                    return $item;
                }, $counts));
            } elseif ($question->question_type === TracerQuestionType::RATING_SCALE->value) {
                $scores = $answersForQuestion
                    ->pluck('answer_number')
                    ->filter(fn ($v): bool => $v !== null)
                    ->values();

                $averageScore = $scores->isNotEmpty() ? round((float) $scores->avg(), 2) : null;

                for ($scale = 1; $scale <= 5; $scale++) {
                    $count = $scores->filter(fn ($v): bool => (int) $v === $scale)->count();
                    $distribution[] = [
                        'label' => "Skala {$scale}",
                        'value' => (string) $scale,
                        'count' => $count,
                        'percentage' => $scores->isNotEmpty() ? round(($count / $scores->count()) * 100, 1) : 0,
                    ];
                }
            } else {
                $sampleTexts = $answersForQuestion
                    ->map(fn ($ans) => $question->question_type === TracerQuestionType::DATE->value
                        ? $ans->answer_date?->format('Y-m-d')
                        : $ans->answer_text)
                    ->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '')
                    ->take(10)
                    ->values()
                    ->all();
            }

            return [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'category_key' => $question->category_key,
                'answered_count' => $answeredCount,
                'average_score' => $averageScore,
                'distribution' => $distribution,
                'sample_texts' => $sampleTexts,
            ];
        })->values();

        return [
            'target_count' => $targetCount,
            'submitted_count' => $submittedCount,
            'draft_count' => $draftCount,
            'not_filled_count' => $notFilledCount,
            'response_rate' => $responseRate,
            'has_responses' => $submittedCount > 0,
            'question_summaries' => $questionSummaries,
            'responses' => $responses->map(function (TracerStudyResponse $response) use ($period): array {
                $answersByQuestion = $response->answers->keyBy('tracer_study_question_id');
                $formattedAnswers = $period->questions->map(function (TracerStudyQuestion $question) use ($answersByQuestion): array {
                    $ans = $answersByQuestion->get($question->id);
                    $display = '-';

                    if ($ans !== null) {
                        $optionLabels = $question->options->pluck('label', 'value')->all();
                        if ($question->question_type === TracerQuestionType::MULTIPLE_CHOICE->value && is_array($ans->answer_json)) {
                            $labels = array_map(fn ($v) => (string) ($optionLabels[(string) $v] ?? $v), $ans->answer_json);
                            $display = $labels !== [] ? implode(', ', $labels) : '-';
                        } elseif ($question->question_type === TracerQuestionType::SINGLE_CHOICE->value && $ans->answer_text !== null && $ans->answer_text !== '') {
                            $display = (string) ($optionLabels[$ans->answer_text] ?? $ans->answer_text);
                        } elseif ($question->question_type === TracerQuestionType::RATING_SCALE->value && $ans->answer_number !== null) {
                            $display = "Skala {$ans->answer_number} / 5";
                        } elseif ($question->question_type === TracerQuestionType::DATE->value && $ans->answer_date !== null) {
                            $display = $ans->answer_date->format('Y-m-d');
                        } elseif ($ans->answer_number !== null) {
                            $display = (string) $ans->answer_number;
                        } elseif ($ans->answer_text !== null && trim($ans->answer_text) !== '') {
                            $display = $ans->answer_text;
                        }
                    }

                    return [
                        'question_id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'answer_display' => $display,
                    ];
                })->values()->all();

                return [
                    'id' => $response->id,
                    'alumnus_id' => $response->alumnus_id,
                    'alumnus_name' => $response->alumnus?->full_name,
                    'nis' => $response->alumnus?->nis,
                    'unit_code' => $response->alumnus?->educationUnit?->code,
                    'graduation_year' => $response->alumnus?->graduation_year,
                    'status' => $response->status,
                    'allow_revision' => $response->allow_revision,
                    'submitted_at' => $response->submitted_at?->toDateTimeString(),
                    'answers' => $formattedAnswers,
                ];
            })->values(),
        ];
    }
}
