<?php

namespace App\Http\Controllers\Alumni;

use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\AlumniProfileUpdateRequest;
use App\Models\AlumniProfileChangeRequest;
use App\Models\Alumnus;
use App\Models\LegalizationRequest;
use App\Models\TracerStudyPeriod;
use App\Models\TracerStudyResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $alumnus = $request->user()->resolveAlumnus()?->load([
            'educationUnit:id,code,name',
            'user:id,name,username,email,is_active',
        ]);

        $legalizationCount = 0;
        $latestLegalization = null;
        $legalizationHistory = [];
        $profileChangeRequests = [];
        $profileCompleteness = ['filled' => 0, 'total' => 6, 'percentage' => 0];
        $tracerSummary = [
            'available_count' => 0,
            'submitted_count' => 0,
            'pending_period_id' => null,
            'pending_period_title' => null,
        ];

        if ($alumnus !== null) {
            $checkFields = [
                $alumnus->phone,
                $alumnus->email,
                $alumnus->address,
                $alumnus->current_activity,
                $alumnus->job_title,
                $alumnus->institution_name,
            ];
            $filled = count(array_filter($checkFields, fn ($v): bool => $v !== null && trim((string) $v) !== ''));
            $profileCompleteness = [
                'filled' => $filled,
                'total' => 6,
                'percentage' => (int) round(($filled / 6) * 100),
            ];

            $legalizationQuery = LegalizationRequest::query()
                ->with('documentType:id,code,name')
                ->where('alumnus_id', $alumnus->id);

            $legalizationCount = (clone $legalizationQuery)->count();
            $legalizationHistory = (clone $legalizationQuery)
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
            $latestLegalization = $legalizationHistory->first();

            $profileChangeRequests = AlumniProfileChangeRequest::query()
                ->where('alumnus_id', $alumnus->id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            $activePeriods = TracerStudyPeriod::query()
                ->where('is_active', true)
                ->orderByDesc('id')
                ->get()
                ->filter(fn (TracerStudyPeriod $period): bool => $period->appliesToAlumnus($alumnus))
                ->values();

            $submittedIds = TracerStudyResponse::query()
                ->where('alumnus_id', $alumnus->id)
                ->where('status', 'submitted')
                ->whereIn('tracer_study_period_id', $activePeriods->pluck('id')->all() ?: [0])
                ->pluck('tracer_study_period_id')
                ->all();

            $pendingPeriod = $activePeriods->first(
                fn (TracerStudyPeriod $period): bool => ! in_array($period->id, $submittedIds, true)
            );

            $tracerSummary = [
                'available_count' => $activePeriods->count(),
                'submitted_count' => count($submittedIds),
                'pending_period_id' => $pendingPeriod?->id,
                'pending_period_title' => $pendingPeriod?->title,
            ];
        }

        return Inertia::render('dashboards/alumni', [
            'alumnus' => $alumnus,
            'profileCompleteness' => $profileCompleteness,
            'legalizationCount' => $legalizationCount,
            'latestLegalization' => $latestLegalization,
            'legalizationHistory' => $legalizationHistory,
            'profileChangeRequests' => $profileChangeRequests,
            'tracerSummary' => $tracerSummary,
        ]);
    }

    public function showAlumnus(Alumnus $alumnus): Response
    {
        $this->authorize('view', $alumnus);

        return Inertia::render('alumni/profile', [
            'alumnus' => $alumnus->load([
                'educationUnit:id,code,name',
                'user:id,name,username,email,is_active',
                'profileChangeRequests',
            ]),
        ]);
    }

    public function editProfile(Request $request): Response
    {
        $alumnus = $request->user()->resolveAlumnus()?->load([
            'educationUnit:id,code,name',
            'user:id,name,username,email,is_active',
            'profileChangeRequests',
        ]);

        if ($alumnus === null) {
            abort(403, 'Profil alumni tidak ditemukan.');
        }

        $this->authorize('view', $alumnus);

        return Inertia::render('alumni/profile', [
            'alumnus' => $alumnus,
        ]);
    }

    public function updateProfile(AlumniProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $alumnus = $user->resolveAlumnus();

        if ($alumnus === null) {
            abort(403, 'Profil alumni tidak ditemukan.');
        }

        $this->authorize('update', $alumnus);
        $validated = $request->validated();

        DB::transaction(function () use ($alumnus, $user, $validated): void {
            $nextEmail = isset($validated['email']) ? trim($validated['email']) : $user->email;

            $alumnus->update([
                'phone' => $validated['phone'] ?? $alumnus->phone,
                'email' => $nextEmail,
                'address' => $validated['address'] ?? $alumnus->address,
                'current_activity' => $validated['current_activity'] ?? $alumnus->current_activity,
                'job_title' => $validated['job_title'] ?? $alumnus->job_title,
                'institution_name' => $validated['institution_name'] ?? $alumnus->institution_name,
            ]);

            if ($user->email !== $nextEmail && $user->master_data_id === null && ! app(\App\Services\MasterData\MdmRepository::class)->isLiveMode()) {
                $user->update(['email' => $nextEmail]);
            }
        });

        return back()->with('success', 'Profil kontak dan pekerjaan alumni berhasil diperbarui.');
    }

    public function requestProfileChange(Request $request): RedirectResponse
    {
        $alumnus = $request->user()->resolveAlumnus();

        if ($alumnus === null) {
            abort(403, 'Profil alumni tidak ditemukan.');
        }

        $this->authorize('view', $alumnus);

        $validated = $request->validate([
            'field_name' => ['required', Rule::in(['full_name', 'nis', 'nisn', 'graduation_year', 'last_class_name', 'birth_place'])],
            'requested_value' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'field_name.required' => 'Pilih kolom administratif yang ingin diajukan perubahannya.',
            'requested_value.required' => 'Nilai perubahan yang diusulkan wajib diisi.',
            'reason.required' => 'Alasan pengajuan perubahan wajib diisi.',
        ]);

        AlumniProfileChangeRequest::create([
            'alumnus_id' => $alumnus->id,
            'field_name' => $validated['field_name'],
            'requested_value' => trim($validated['requested_value']),
            'reason' => trim($validated['reason']),
            'status' => 'diajukan',
        ]);

        return back()->with('success', 'Pengajuan perubahan data administratif berhasil dikirim ke admin untuk verifikasi.');
    }
}
