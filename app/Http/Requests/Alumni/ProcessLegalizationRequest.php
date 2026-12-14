<?php

namespace App\Http\Requests\Alumni;

use App\Enums\LegalizationStatus;
use App\Models\LegalizationRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProcessLegalizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var LegalizationRequest|null $legalizationRequest */
        $legalizationRequest = $this->route('legalizationRequest');

        return $legalizationRequest !== null
            && ($this->user()?->can('process', $legalizationRequest) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(LegalizationStatus::values())],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
            'result_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    $this->input('status') === LegalizationStatus::DITOLAK->value
                    && trim((string) $this->input('rejection_reason')) === ''
                ) {
                    $validator->errors()->add('rejection_reason', 'Alasan penolakan wajib diisi jika status diubah menjadi Ditolak.');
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
            'status.required' => 'Status permohonan wajib dipilih.',
            'result_file.mimes' => 'Dokumen hasil legalisasi harus berformat PDF, JPG, JPEG, atau PNG.',
            'result_file.max' => 'Ukuran dokumen hasil legalisasi maksimal 5 MB.',
        ];
    }
}
