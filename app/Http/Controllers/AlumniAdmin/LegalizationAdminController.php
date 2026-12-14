<?php

namespace App\Http\Controllers\AlumniAdmin;

use App\Enums\LegalizationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\ProcessLegalizationRequest;
use App\Models\LegalizationDocumentType;
use App\Models\LegalizationRequest;
use App\Models\LegalizationRequestHistory;
use App\Support\MasterDataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegalizationAdminController extends Controller
{
    public function index(Request $request): Response|StreamedResponse
    {
        $this->authorize('viewAny', LegalizationRequest::class);

        $user = $request->user();
        if (! $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH)) {
            abort(403);
        }

        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $query = LegalizationRequest::query()
            ->with([
                'alumnus:id,full_name,nis,graduation_year',
                'educationUnit:id,code,name',
                'documentType:id,code,name',
                'processor:id,name',
            ]);

        if (! $isFoundationAdmin) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } else {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }
        }

        $status = (string) $request->string('status');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $search = trim((string) $request->string('search'));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('request_number', 'like', "%{$search}%")
                    ->orWhereHas('alumnus', fn (Builder $aq) => $aq->where('full_name', 'like', "%{$search}%"));
            });
        }

        $query->orderByDesc('submitted_at')->orderByDesc('id');

        if ((string) $request->string('export') === 'csv') {
            return $this->streamCsv($query->get());
        }

        return Inertia::render('alumni-admin/legalization/index', [
            'requests' => $query->paginate(15)->withQueryString(),
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'statusOptions' => $this->statusOptions(),
            'filters' => [
                'search' => $search,
                'education_unit_id' => (string) $request->string('education_unit_id'),
                'status' => $status,
            ],
            'isFoundationAdmin' => $isFoundationAdmin,
            'canManageDocumentTypes' => $user->can('manageDocumentTypes', LegalizationRequest::class),
        ]);
    }

    public function show(Request $request, LegalizationRequest $legalizationRequest): Response
    {
        $this->authorize('view', $legalizationRequest);

        $legalizationRequest->load([
            'alumnus:id,full_name,nis,nisn,graduation_year,phone,email,address',
            'educationUnit:id,code,name',
            'documentType:id,code,name,description,requires_supporting_file',
            'processor:id,name',
            'histories.changedByUser:id,name',
        ]);

        return Inertia::render('alumni-admin/legalization/show', [
            'legalization' => $legalizationRequest,
            'statusOptions' => $this->statusOptions(),
            'canProcess' => $request->user()->can('process', $legalizationRequest),
        ]);
    }

    public function process(ProcessLegalizationRequest $request, LegalizationRequest $legalizationRequest): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $previousStatus = $legalizationRequest->status;
        $newStatus = (string) $validated['status'];

        $resultPath = $legalizationRequest->result_file_path;
        $resultName = $legalizationRequest->result_file_name;

        if ($request->hasFile('result_file')) {
            $file = $request->file('result_file');
            $resultPath = $file->store('legalization/results', 'local');
            $resultName = $file->getClientOriginalName();
        }

        DB::transaction(function () use (
            $legalizationRequest,
            $previousStatus,
            $newStatus,
            $validated,
            $resultPath,
            $resultName,
            $user
        ): void {
            $legalizationRequest->update([
                'status' => $newStatus,
                'admin_notes' => $validated['admin_notes'] ?? $legalizationRequest->admin_notes,
                'rejection_reason' => $newStatus === LegalizationStatus::DITOLAK->value
                    ? ($validated['rejection_reason'] ?? null)
                    : null,
                'result_file_path' => $resultPath,
                'result_file_name' => $resultName,
                'processed_by' => $user->id,
                'last_status_changed_at' => now(),
            ]);

            $noteParts = [];
            if (! empty($validated['admin_notes'])) {
                $noteParts[] = $validated['admin_notes'];
            }
            if ($newStatus === LegalizationStatus::DITOLAK->value && ! empty($validated['rejection_reason'])) {
                $noteParts[] = 'Alasan penolakan: '.$validated['rejection_reason'];
            }
            if ($resultPath !== null && request()->hasFile('result_file')) {
                $noteParts[] = 'Dokumen hasil legalisasi diunggah oleh petugas.';
            }

            LegalizationRequestHistory::create([
                'legalization_request_id' => $legalizationRequest->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'changed_by' => $user->id,
                'notes' => $noteParts !== [] ? implode(' | ', $noteParts) : 'Pembaruan status permohonan oleh petugas.',
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Status permohonan legalisasi berhasil diperbarui.');
    }

    public function documentTypes(Request $request): Response
    {
        $this->authorize('manageDocumentTypes', LegalizationRequest::class);

        return Inertia::render('alumni-admin/legalization/document-types', [
            'documentTypes' => LegalizationDocumentType::query()->orderBy('name')->get(),
        ]);
    }

    public function storeDocumentType(Request $request): RedirectResponse
    {
        $this->authorize('manageDocumentTypes', LegalizationRequest::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique(LegalizationDocumentType::class, 'code')],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'requires_supporting_file' => ['boolean'],
            'supporting_file_note' => ['nullable', 'string', 'max:255'],
            'max_copies' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        LegalizationDocumentType::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'requires_supporting_file' => (bool) ($validated['requires_supporting_file'] ?? true),
            'supporting_file_note' => $validated['supporting_file_note'] ?? null,
            'max_copies' => (int) $validated['max_copies'],
            'is_active' => true,
        ]);

        return back()->with('success', 'Jenis dokumen legalisasi baru berhasil ditambahkan.');
    }

    public function toggleDocumentType(LegalizationDocumentType $documentType): RedirectResponse
    {
        $this->authorize('manageDocumentTypes', LegalizationRequest::class);

        $documentType->update(['is_active' => ! $documentType->is_active]);

        return back()->with('success', "Status jenis dokumen {$documentType->name} berhasil diperbarui.");
    }

    private function streamCsv($records): StreamedResponse
    {
        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Nomor Permohonan',
                'Tanggal Pengajuan',
                'Nama Alumni',
                'Unit Pendidikan',
                'Jenis Dokumen',
                'Jumlah Lembar',
                'Keperluan',
                'Status',
                'Petugas Pemroses',
                'Perubahan Terakhir',
            ]);

            foreach ($records as $row) {
                fputcsv($handle, [
                    $row->request_number,
                    $row->submitted_at?->format('Y-m-d H:i'),
                    $row->alumnus?->full_name,
                    $row->educationUnit?->name,
                    $row->documentType?->name,
                    $row->quantity,
                    $row->purpose,
                    $row->statusLabel(),
                    $row->processor?->name ?? '-',
                    $row->last_status_changed_at?->format('Y-m-d H:i'),
                ]);
            }

            fclose($handle);
        }, 'rekap-permohonan-legalisasi.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            static fn (LegalizationStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            LegalizationStatus::cases()
        );
    }
}
