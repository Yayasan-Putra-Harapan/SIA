<?php

namespace App\Http\Controllers\Alumni;

use App\Enums\LegalizationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\StoreLegalizationRequest;
use App\Models\LegalizationDocumentType;
use App\Models\LegalizationRequest;
use App\Models\LegalizationRequestHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegalizationController extends Controller
{
    public function index(Request $request): Response
    {
        $alumnus = $request->user()->resolveAlumnus();

        if ($alumnus === null) {
            abort(403, 'Profil alumni tidak ditemukan.');
        }

        $requests = LegalizationRequest::query()
            ->with([
                'documentType:id,code,name',
                'educationUnit:id,code,name',
                'processor:id,name',
            ])
            ->where('alumnus_id', $alumnus->id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $documentTypes = LegalizationDocumentType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return Inertia::render('alumni/legalization/index', [
            'alumnus' => $alumnus->load('educationUnit:id,code,name'),
            'documentTypes' => $documentTypes,
            'requests' => $requests,
        ]);
    }

    public function store(StoreLegalizationRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $alumnus = $user->resolveAlumnus();

        $supportingPath = null;
        $supportingName = null;

        if ($request->hasFile('supporting_file')) {
            $file = $request->file('supporting_file');
            $supportingPath = $file->store('legalization/supporting', 'local');
            $supportingName = $file->getClientOriginalName();
        }

        $legalization = DB::transaction(function () use ($alumnus, $user, $validated, $supportingPath, $supportingName): LegalizationRequest {
            $requestNumber = 'LEG-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));

            $record = LegalizationRequest::create([
                'request_number' => $requestNumber,
                'alumnus_id' => $alumnus->id,
                'education_unit_id' => $alumnus->education_unit_id,
                'document_type_id' => (int) $validated['document_type_id'],
                'purpose' => trim($validated['purpose']),
                'quantity' => (int) $validated['quantity'],
                'supporting_file_path' => $supportingPath,
                'supporting_file_name' => $supportingName,
                'status' => LegalizationStatus::DIAJUKAN->value,
                'submitted_at' => now(),
                'last_status_changed_at' => now(),
            ]);

            LegalizationRequestHistory::create([
                'legalization_request_id' => $record->id,
                'previous_status' => null,
                'new_status' => LegalizationStatus::DIAJUKAN->value,
                'changed_by' => $user->id,
                'notes' => 'Permohonan legalisasi diajukan oleh alumni.',
                'created_at' => now(),
            ]);

            return $record;
        });

        return redirect()
            ->route('alumni.legalization.show', $legalization)
            ->with('success', "Permohonan legalisasi {$legalization->request_number} berhasil diajukan.");
    }

    public function show(LegalizationRequest $legalizationRequest): Response
    {
        $this->authorize('view', $legalizationRequest);

        $legalizationRequest->load([
            'alumnus:id,full_name,nis,nisn,graduation_year',
            'educationUnit:id,code,name',
            'documentType:id,code,name,description',
            'processor:id,name',
            'histories.changedByUser:id,name',
        ]);

        return Inertia::render('alumni/legalization/show', [
            'legalization' => $legalizationRequest,
        ]);
    }

    public function downloadFile(Request $request, LegalizationRequest $legalizationRequest, string $kind): StreamedResponse
    {
        $this->authorize('downloadFile', $legalizationRequest);

        if ($kind === 'supporting') {
            $path = $legalizationRequest->supporting_file_path;
            $name = $legalizationRequest->supporting_file_name ?: 'dokumen-pendukung';
        } elseif ($kind === 'result') {
            $path = $legalizationRequest->result_file_path;
            $name = $legalizationRequest->result_file_name ?: 'dokumen-hasil-legalisasi';
        } else {
            abort(404);
        }

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Berkas dokumen tidak ditemukan.');
        }

        return Storage::disk('local')->download($path, $name);
    }
}
