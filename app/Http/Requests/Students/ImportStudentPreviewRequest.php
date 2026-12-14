<?php

namespace App\Http\Requests\Students;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class ImportStudentPreviewRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'File CSV wajib dipilih.',
            'file.mimes' => 'Format file yang didukung adalah CSV (.csv).',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ];
    }
}
