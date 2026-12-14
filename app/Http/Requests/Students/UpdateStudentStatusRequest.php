<?php

namespace App\Http\Requests\Students;

use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Student|null $student */
        $student = $this->route('student');

        return $student !== null && ($this->user()?->can('update', $student) ?? false);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(StudentStatus::values())],
            'reason' => ['nullable', 'string', 'max:255'],
            'effective_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status baru siswa wajib dipilih.',
            'status.in' => 'Status siswa tidak valid.',
        ];
    }
}
