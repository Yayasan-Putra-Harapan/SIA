<?php

namespace App\Http\Requests\MasterData;

use App\Enums\UserRole;
use App\Models\EducationUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEducationUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var EducationUnit|null $unit */
        $unit = $this->route('educationUnit');

        return $unit !== null && ($this->user()?->can('update', $unit) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var EducationUnit $unit */
        $unit = $this->route('educationUnit');
        $isFoundationAdmin = $this->user()?->hasRole(UserRole::ADMIN_YAYASAN) ?? false;

        if (! $isFoundationAdmin) {
            return [
                'address' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:30'],
            ];
        }

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique(EducationUnit::class, 'code')->ignore($unit->id)->whereNull('deleted_at'),
            ],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique(EducationUnit::class, 'name')->ignore($unit->id)->whereNull('deleted_at'),
            ],
            'level' => ['required', Rule::in(['kb', 'tpa', 'tk', 'sd', 'smp', 'sma', 'boarding'])],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if ($this->has('code')) {
            $merged['code'] = strtoupper(trim((string) $this->input('code')));
        }
        if ($this->has('name')) {
            $merged['name'] = trim((string) $this->input('name'));
        }
        if ($this->has('address')) {
            $merged['address'] = trim((string) $this->input('address')) !== '' ? trim((string) $this->input('address')) : null;
        }
        if ($this->has('phone')) {
            $merged['phone'] = trim((string) $this->input('phone')) !== '' ? trim((string) $this->input('phone')) : null;
        }
        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode unit pendidikan wajib diisi.',
            'code.unique' => 'Kode unit pendidikan sudah terdaftar.',
            'name.required' => 'Nama unit pendidikan wajib diisi.',
            'name.unique' => 'Nama unit pendidikan sudah terdaftar.',
            'level.required' => 'Jenjang pendidikan wajib dipilih.',
        ];
    }
}
