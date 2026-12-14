<?php

namespace App\Http\Requests\Grades;

use App\Enums\UserRole;
use App\Models\AssessmentComponent;
use App\Models\Subject;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAssessmentComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:100'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $requestedUnitId = $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null;
                $unitId = MasterDataScope::resolveTargetUnitId($this->user(), $requestedUnitId);
                $subjectId = $this->filled('subject_id') ? (int) $this->input('subject_id') : null;

                if ($subjectId !== null) {
                    $repo = app(MdmRepository::class);
                    $subjectMatches = $repo->isLiveMode()
                        ? (($s = $repo->findSubject($subjectId)) !== null && (int) $s->education_unit_id === $unitId)
                        : Subject::query()
                            ->whereKey($subjectId)
                            ->where('education_unit_id', $unitId)
                            ->exists();

                    if (! $subjectMatches) {
                        $validator->errors()->add('subject_id', 'Mata pelajaran tidak berasal dari unit yang dipilih.');
                    }
                }

                if ($this->filled('weight')) {
                    $existingWeightSum = (float) AssessmentComponent::query()
                        ->where('education_unit_id', $unitId)
                        ->when(
                            $subjectId === null,
                            fn ($q) => $q->whereNull('subject_id'),
                            fn ($q) => $q->where('subject_id', $subjectId)
                        )
                        ->where('is_active', true)
                        ->sum('weight');

                    if (($existingWeightSum + (float) $this->input('weight')) > 100.0) {
                        $validator->errors()->add(
                            'weight',
                            "Total bobot komponen pada cakupan ini melebihi 100% (saat ini {$existingWeightSum}%)."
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
            'code.required' => 'Kode komponen penilaian wajib diisi.',
            'name.required' => 'Nama komponen penilaian wajib diisi.',
            'weight.max' => 'Bobot komponen maksimal 100%.',
        ];
    }
}
