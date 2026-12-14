<?php

namespace App\Http\Controllers\ReportCards;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportCards\UpdateReportCardTemplateRequest;
use App\Models\EducationUnit;
use App\Models\ReportCard;
use App\Models\ReportCardTemplate;
use App\Models\Subject;
use App\Services\MasterData\MdmRepository;
use App\Services\ReportCardService;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportCardTemplateController extends Controller
{
    public function __construct(
        private readonly ReportCardService $reportCardService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $units = MasterDataScope::accessibleUnits($user);

        if ($units->isEmpty()) {
            abort(403, 'Unit pendidikan Anda belum dikonfigurasi.');
        }

        $selectedUnitId = $isFoundationAdmin
            ? ($request->integer('education_unit_id') ?: ($units->firstWhere('code', 'SD')?->id ?? $units->first()->id))
            : ($user->education_unit_id ?? 0);

        $isLive = $this->mdmRepository->isLiveMode();
        $unit = $isLive
            ? ($this->mdmRepository->findUnit($selectedUnitId) ?? abort(404))
            : EducationUnit::query()->findOrFail($selectedUnitId);
        $this->authorize('manageTemplate', [ReportCard::class, $unit]);

        $template = $this->reportCardService->resolveTemplateForUnit($unit);

        $subjects = $isLive
            ? $this->mdmRepository->subjects()
                ->where('education_unit_id', (int) $unit->id)
                ->sortBy('name')
                ->values()
            : Subject::query()
                ->where('education_unit_id', $unit->id)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'default_kkm', 'is_active']);

        $configuredBySubject = $template->templateSubjects->keyBy('subject_id');

        $subjectRows = $subjects->values()->map(function (Subject $subject, int $idx) use ($configuredBySubject, $unit): array {
            $cfg = $configuredBySubject->get($subject->id);

            return [
                'subject_id' => $subject->id,
                'code' => $subject->code,
                'name' => $subject->name,
                'default_kkm' => $subject->default_kkm,
                'is_active' => $subject->is_active,
                'subject_group' => $cfg?->subject_group ?? (strtolower($unit->level) === 'sma' ? 'Kelompok Mata Pelajaran Umum' : ''),
                'sort_order' => $cfg?->sort_order ?? ($idx + 1),
                'is_included' => $cfg?->is_included ?? true,
                'custom_description_template' => $cfg?->custom_description_template ?? '',
            ];
        })->sortBy('sort_order')->values()->all();

        $versions = ReportCardTemplate::query()
            ->with('updatedByUser:id,name')
            ->where('education_unit_id', $unit->id)
            ->orderByDesc('version_number')
            ->get(['id', 'name', 'version_number', 'is_active', 'updated_by', 'updated_at'])
            ->map(static fn (ReportCardTemplate $v): array => [
                'id' => $v->id,
                'name' => $v->name,
                'version_number' => $v->version_number,
                'is_active' => $v->is_active,
                'updated_by' => $v->updatedByUser?->name ?? 'Sistem',
                'updated_at' => $v->updated_at?->translatedFormat('d M Y H:i'),
            ])
            ->values()
            ->all();

        return Inertia::render('report-cards/template', [
            'unit' => $unit,
            'units' => $units,
            'isFoundationAdmin' => $isFoundationAdmin,
            'template' => [
                'id' => $template->id,
                'version_number' => $template->version_number,
                'name' => $template->name,
                'foundation_name' => $template->foundation_name,
                'school_name' => $template->school_name ?: $unit->name,
                'school_address' => $template->school_address ?: '',
                'school_phone' => $template->school_phone ?: '',
                'logo_path' => $template->logo_path ?: '/images/logo.png',
                'report_title' => $template->report_title,
                'subtitle' => $template->subtitle ?: '',
                'issue_place' => $template->issue_place,
                'issue_date' => $template->issue_date?->format('Y-m-d') ?? '',
                'principal_name' => $template->principal_name ?: '',
                'principal_nip' => $template->principal_nip ?: '',
                'show_nisn' => $template->show_nisn,
                'show_birth_info' => $template->show_birth_info,
                'show_gender' => $template->show_gender,
                'show_phase' => $template->show_phase,
                'show_student_address' => $template->show_student_address,
                'show_predicate' => $template->show_predicate,
                'show_grade_description' => $template->show_grade_description,
                'show_subject_groups' => $template->show_subject_groups,
                'show_extracurricular' => $template->show_extracurricular,
                'show_attendance' => $template->show_attendance,
                'show_homeroom_notes' => $template->show_homeroom_notes,
                'show_promotion_decision' => $template->show_promotion_decision,
                'show_parent_signature' => $template->show_parent_signature,
                'predicate_rules' => $template->predicate_rules ?: ReportCardTemplate::defaultPredicateRules(),
                'notes' => $template->notes ?: '',
            ],
            'subjectConfigs' => $subjectRows,
            'versions' => $versions,
        ]);
    }

    public function update(UpdateReportCardTemplateRequest $request, EducationUnit $educationUnit): RedirectResponse
    {
        $this->authorize('manageTemplate', [ReportCard::class, $educationUnit]);

        $validated = $request->validated();
        $subjects = $validated['subjects'] ?? [];
        unset($validated['subjects']);

        $saved = $this->reportCardService->saveTemplateVersion(
            $educationUnit,
            $validated,
            $subjects,
            $request->user()
        );

        return back()->with(
            'success',
            sprintf('Template rapor %s berhasil disimpan (Versi %d).', $educationUnit->code, $saved->version_number)
        );
    }
}
