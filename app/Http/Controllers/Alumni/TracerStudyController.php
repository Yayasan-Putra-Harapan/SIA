<?php

namespace App\Http\Controllers\Alumni;

use App\Enums\TracerQuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\SubmitTracerStudyResponseRequest;
use App\Models\TracerStudyAnswer;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TracerStudyController extends Controller
{
    public function index(Request $request): Response
    {
        $alumnus = $request->user()->resolveAlumnus();

        if ($alumnus === null) {
            abort(403, 'Profil alumni tidak ditemukan.');
        }

        $periods = TracerStudyPeriod::query()
            ->with('educationUnit:id,code,name')
            ->withCount('questions')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (TracerStudyPeriod $period): bool => $period->appliesToAlumnus($alumnus))
            ->values();

        $responses = TracerStudyResponse::query()
            ->where('alumnus_id', $alumnus->id)
            ->whereIn('tracer_study_period_id', $periods->pluck('id')->all() ?: [0])
            ->get()
            ->keyBy('tracer_study_period_id');

        $periodRows = $periods->map(function (TracerStudyPeriod $period) use ($responses): array {
            /** @var TracerStudyResponse|null $response */
            $response = $responses->get($period->id);

            return [
                'id' => $period->id,
                'title' => $period->title,
                'description' => $period->description,
                'education_unit' => $period->educationUnit,
                'target_graduation_years' => $period->target_graduation_years,
                'starts_at' => $period->starts_at?->format('Y-m-d'),
                'ends_at' => $period->ends_at?->format('Y-m-d'),
                'questions_count' => $period->questions_count,
                'response_status' => $response?->status ?? 'unfilled',
                'allow_revision' => (bool) ($response?->allow_revision ?? false),
                'submitted_at' => $response?->submitted_at?->toDateTimeString(),
            ];
        })->values();

        return Inertia::render('alumni/tracer-study/index', [
            'alumnus' => $alumnus->load('educationUnit:id,code,name'),
            'periods' => $periodRows,
        ]);
    }

    public function show(Request $request, TracerStudyPeriod $period): Response
    {
        $this->authorize('fill', $period);

        $alumnus = $request->user()->resolveAlumnus();
        $period->load(['educationUnit:id,code,name', 'questions.options']);

        $response = TracerStudyResponse::query()
            ->with('answers')
            ->where('tracer_study_period_id', $period->id)
            ->where('alumnus_id', $alumnus->id)
            ->first();

        $initialAnswers = [];
        if ($response !== null) {
            foreach ($response->answers as $ans) {
                if ($ans->answer_json !== null) {
                    $initialAnswers[$ans->tracer_study_question_id] = $ans->answer_json;
                } elseif ($ans->answer_number !== null) {
                    $initialAnswers[$ans->tracer_study_question_id] = (string) $ans->answer_number;
                } elseif ($ans->answer_date !== null) {
                    $initialAnswers[$ans->tracer_study_question_id] = $ans->answer_date->format('Y-m-d');
                } else {
                    $initialAnswers[$ans->tracer_study_question_id] = $ans->answer_text ?? '';
                }
            }
        }

        $isLocked = $response !== null
            && $response->status === 'submitted'
            && ! $response->allow_revision;

        return Inertia::render('alumni/tracer-study/show', [
            'period' => $period,
            'response' => $response ? [
                'id' => $response->id,
                'status' => $response->status,
                'allow_revision' => $response->allow_revision,
                'submitted_at' => $response->submitted_at?->toDateTimeString(),
            ] : null,
            'initialAnswers' => $initialAnswers,
            'isLocked' => $isLocked,
        ]);
    }

    public function submit(SubmitTracerStudyResponseRequest $request, TracerStudyPeriod $period): RedirectResponse
    {
        $validated = $request->validated();
        $alumnus = $request->user()->resolveAlumnus();
        $isFinalSubmit = $validated['action'] === 'submit';
        $answersPayload = (array) ($validated['answers'] ?? []);

        $period->loadMissing('questions');

        DB::transaction(function () use ($period, $alumnus, $isFinalSubmit, $answersPayload): void {
            $response = TracerStudyResponse::query()->firstOrNew([
                'tracer_study_period_id' => $period->id,
                'alumnus_id' => $alumnus->id,
            ]);

            $response->status = $isFinalSubmit ? 'submitted' : 'draft';
            if ($isFinalSubmit) {
                $response->submitted_at = now();
                $response->allow_revision = false;
            }
            $response->save();

            foreach ($period->questions as $question) {
                $rawValue = $answersPayload[$question->id] ?? null;

                $answerData = [
                    'answer_text' => null,
                    'answer_json' => null,
                    'answer_number' => null,
                    'answer_date' => null,
                ];

                if ($question->question_type === TracerQuestionType::MULTIPLE_CHOICE->value) {
                    $answerData['answer_json'] = is_array($rawValue)
                        ? array_values(array_filter(array_map('strval', $rawValue), fn ($v) => trim($v) !== ''))
                        : null;
                } elseif ($question->question_type === TracerQuestionType::RATING_SCALE->value) {
                    $answerData['answer_number'] = ($rawValue !== null && $rawValue !== '') ? (int) $rawValue : null;
                } elseif ($question->question_type === TracerQuestionType::DATE->value) {
                    $answerData['answer_date'] = ($rawValue !== null && trim((string) $rawValue) !== '') ? trim((string) $rawValue) : null;
                } else {
                    $answerData['answer_text'] = ($rawValue !== null && trim((string) $rawValue) !== '') ? trim((string) $rawValue) : null;
                }

                TracerStudyAnswer::query()->updateOrCreate(
                    [
                        'tracer_study_response_id' => $response->id,
                        'tracer_study_question_id' => $question->id,
                    ],
                    $answerData
                );
            }
        });

        $message = $isFinalSubmit
            ? 'Jawaban tracer study berhasil dikirim final. Terima kasih atas partisipasi Anda.'
            : 'Draf jawaban tracer study berhasil disimpan.';

        return redirect()
            ->route('alumni.tracer-study.show', $period)
            ->with('success', $message);
    }
}
