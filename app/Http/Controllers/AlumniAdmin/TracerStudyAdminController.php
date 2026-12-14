<?php

namespace App\Http\Controllers\AlumniAdmin;

use App\Enums\TracerQuestionType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\StoreTracerStudyPeriodRequest;
use App\Models\TracerStudyOption;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyQuestion;
use App\Models\TracerStudyResponse;
use App\Services\TracerStudyReportService;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TracerStudyAdminController extends Controller
{
    public function __construct(private readonly TracerStudyReportService $reportService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', TracerStudyPeriod::class);

        $user = $request->user();
        if (! $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH)) {
            abort(403);
        }

        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $periods = TracerStudyPeriod::query()
            ->with(['educationUnit:id,code,name'])
            ->withCount([
                'questions',
                'responses as submitted_responses_count' => fn ($q) => $q
                    ->where('status', 'submitted')
                    ->when(
                        ! $isFoundationAdmin,
                        fn ($rq) => $rq->whereHas('alumnus', fn ($aq) => $aq->where('education_unit_id', $user->education_unit_id ?? 0))
                    ),
            ])
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where(function ($sub) use ($user): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $user->education_unit_id ?? 0);
                })
            )
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('alumni-admin/tracer-study/index', [
            'periods' => $periods,
            'canManage' => $user->can('manage', TracerStudyPeriod::class),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('manage', TracerStudyPeriod::class);

        return Inertia::render('alumni-admin/tracer-study/create', [
            'units' => MasterDataScope::accessibleUnits($request->user()),
            'questionTypes' => array_map(
                static fn (TracerQuestionType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ],
                TracerQuestionType::cases()
            ),
        ]);
    }

    public function store(StoreTracerStudyPeriodRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $period = DB::transaction(function () use ($validated, $request): TracerStudyPeriod {
            $period = TracerStudyPeriod::create([
                'title' => trim($validated['title']),
                'description' => $validated['description'] ?? null,
                'education_unit_id' => ! empty($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null,
                'target_graduation_years' => $validated['target_graduation_years'] ?? null,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['questions'] as $qIndex => $qItem) {
                $question = TracerStudyQuestion::create([
                    'tracer_study_period_id' => $period->id,
                    'question_text' => trim($qItem['question_text']),
                    'question_type' => $qItem['question_type'],
                    'is_required' => (bool) ($qItem['is_required'] ?? false),
                    'sort_order' => $qIndex + 1,
                    'category_key' => $qItem['category_key'] ?? null,
                ]);

                if (
                    in_array($qItem['question_type'], [
                        TracerQuestionType::SINGLE_CHOICE->value,
                        TracerQuestionType::MULTIPLE_CHOICE->value,
                    ], true)
                    && ! empty($qItem['options'])
                ) {
                    foreach ($qItem['options'] as $optIndex => $optLabel) {
                        $trimmedLabel = trim((string) $optLabel);
                        if ($trimmedLabel === '') {
                            continue;
                        }

                        TracerStudyOption::create([
                            'tracer_study_question_id' => $question->id,
                            'label' => $trimmedLabel,
                            'value' => Str::slug($trimmedLabel, '_') ?: 'opt_'.($optIndex + 1),
                            'sort_order' => $optIndex + 1,
                        ]);
                    }
                }
            }

            return $period;
        });

        return redirect()
            ->route('alumni-admin.tracer.show', $period)
            ->with('success', "Periode tracer study \"{$period->title}\" berhasil dibuat.");
    }

    public function show(Request $request, TracerStudyPeriod $period): Response|StreamedResponse
    {
        $this->authorize('viewReport', $period);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $unitFilter = $isFoundationAdmin
            && (string) $request->string('education_unit_id') !== ''
            && (string) $request->string('education_unit_id') !== 'all'
            ? $request->integer('education_unit_id')
            : null;

        $report = $this->reportService->buildPeriodReport($period, $user, $unitFilter);

        if ((string) $request->string('export') === 'csv') {
            return $this->streamPeriodCsv($period, $report);
        }

        return Inertia::render('alumni-admin/tracer-study/show', [
            'period' => $period->load(['educationUnit:id,code,name', 'questions.options']),
            'report' => $report,
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'filters' => [
                'education_unit_id' => (string) $request->string('education_unit_id', 'all'),
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManage' => $user->can('manage', TracerStudyPeriod::class),
        ]);
    }

    public function toggleActive(TracerStudyPeriod $period): RedirectResponse
    {
        $this->authorize('manage', TracerStudyPeriod::class);

        $period->update(['is_active' => ! $period->is_active]);

        return back()->with('success', 'Status keaktifan periode tracer study diperbarui.');
    }

    public function grantRevision(Request $request, TracerStudyPeriod $period, TracerStudyResponse $response): RedirectResponse
    {
        $this->authorize('manage', TracerStudyPeriod::class);

        if ((int) $response->tracer_study_period_id !== (int) $period->id) {
            abort(404);
        }

        $response->update([
            'allow_revision' => true,
            'revision_granted_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Izin revisi jawaban tracer study telah dibuka untuk alumni terkait.');
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function streamPeriodCsv(TracerStudyPeriod $period, array $report): StreamedResponse
    {
        $period->loadMissing('questions');

        $responses = TracerStudyResponse::query()
            ->with([
                'alumnus:id,full_name,nis,graduation_year,education_unit_id',
                'alumnus.educationUnit:id,code',
                'answers',
            ])
            ->where('tracer_study_period_id', $period->id)
            ->where('status', 'submitted')
            ->whereIn('alumnus_id', collect($report['responses'])->pluck('alumnus_id')->all())
            ->orderBy('submitted_at')
            ->get();

        return response()->streamDownload(function () use ($period, $responses): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = ['NIS', 'Nama Alumni', 'Unit', 'Tahun Lulus', 'Waktu Kirim'];
            foreach ($period->questions as $question) {
                $headers[] = $question->question_text;
            }
            fputcsv($handle, $headers);

            foreach ($responses as $response) {
                $answersByQuestion = $response->answers->keyBy('tracer_study_question_id');
                $row = [
                    $response->alumnus?->nis,
                    $response->alumnus?->full_name,
                    $response->alumnus?->educationUnit?->code,
                    $response->alumnus?->graduation_year,
                    $response->submitted_at?->format('Y-m-d H:i'),
                ];

                foreach ($period->questions as $question) {
                    $ans = $answersByQuestion->get($question->id);
                    if ($ans === null) {
                        $row[] = '';
                    } elseif ($ans->answer_json !== null) {
                        $row[] = implode('; ', $ans->answer_json);
                    } elseif ($ans->answer_number !== null) {
                        $row[] = (string) $ans->answer_number;
                    } elseif ($ans->answer_date !== null) {
                        $row[] = $ans->answer_date->format('Y-m-d');
                    } else {
                        $row[] = $ans->answer_text ?? '';
                    }
                }

                fputcsv($handle, $row);
            }

            fclose($handle);
        }, "rekap-tracer-study-{$period->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
