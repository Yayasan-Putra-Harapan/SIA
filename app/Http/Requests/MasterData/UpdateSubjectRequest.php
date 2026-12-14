<?php

namespace App\Http\Requests\MasterData;

use App\Models\Subject;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Subject|null $subject */
        $subject = $this->route('subject');

        return $subject !== null && ($this->user()?->can('update', $subject) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'education_unit_id' => ['nullable', 'integer', 'exists:education_units,id'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'default_kkm' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Subject $subject */
                $subject = $this->route('subject');
                $requestedUnitId = $this->filled('education_unit_id')
                    ? (int) $this->input('education_unit_id')
                    : $subject->education_unit_id;
                $unitId = MasterDataScope::resolveTargetUnitId($this->user(), $requestedUnitId);
                $code = strtoupper(trim((string) $this->input('code')));

                $repo = app(MdmRepository::class);
                $exists = $repo->isLiveMode()
                    ? $repo->subjects()->contains(fn (Subject $s): bool => (int) $s->id !== (int) $subject->id
                        && (int) $s->education_unit_id === $unitId
                        && strtoupper(trim((string) $s->code)) === $code)
                    : Subject::query()
                        ->where('id', '!=', $subject->id)
                        ->where('education_unit_id', $unitId)
                        ->where('code', $code)
                        ->whereNull('deleted_at')
                        ->exists();

                if ($exists) {
                    $validator->errors()->add('code', 'Kode mata pelajaran sudah ada pada unit pendidikan ini.');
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
            'code.required' => 'Kode mata pelajaran wajib diisi.',
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'default_kkm.required' => 'Nilai KKM wajib diisi.',
            'default_kkm.numeric' => 'Nilai KKM harus berupa angka.',
            'default_kkm.min' => 'Nilai KKM minimal 0.',
            'default_kkm.max' => 'Nilai KKM maksimal 100.',
        ];
    }
}
