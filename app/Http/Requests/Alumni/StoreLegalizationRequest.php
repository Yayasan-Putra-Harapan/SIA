<?php

namespace App\Http\Requests\Alumni;

use App\Models\LegalizationDocumentType;
use App\Models\LegalizationRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreLegalizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', LegalizationRequest::class) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'document_type_id' => ['required', 'integer', 'exists:legalization_document_types,id'],
            'purpose' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'supporting_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->user()?->resolveAlumnus()?->education_unit_id === null) {
                    $validator->errors()->add('document_type_id', 'Unit pendidikan asal alumni belum lengkap. Hubungi admin untuk melengkapi data unit asal.');

                    return;
                }

                $type = LegalizationDocumentType::query()->find((int) $this->input('document_type_id'));
                if ($type === null || ! $type->is_active) {
                    $validator->errors()->add('document_type_id', 'Jenis dokumen yang dipilih tidak aktif atau tidak tersedia.');

                    return;
                }

                if ((int) $this->input('quantity') > $type->max_copies) {
                    $validator->errors()->add('quantity', "Jumlah dokumen maksimal untuk {$type->name} adalah {$type->max_copies} lembar.");
                }

                if ($type->requires_supporting_file && ! $this->hasFile('supporting_file')) {
                    $validator->errors()->add('supporting_file', "Dokumen pendukung wajib diunggah untuk jenis {$type->name}.");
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
            'document_type_id.required' => 'Jenis dokumen wajib dipilih.',
            'purpose.required' => 'Keperluan legalisasi wajib diisi.',
            'quantity.required' => 'Jumlah lembar wajib diisi.',
            'supporting_file.mimes' => 'Format file pendukung harus PDF, JPG, JPEG, atau PNG.',
            'supporting_file.max' => 'Ukuran file pendukung maksimal 5 MB.',
        ];
    }
}
