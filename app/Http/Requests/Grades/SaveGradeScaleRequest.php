<?php

namespace App\Http\Requests\Grades;

use App\Enums\UserRole;
use App\Models\AssessmentComponent;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Support\MasterDataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveGradeScaleRequest extends FormRequest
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
            'min_score' => ['required', 'numeric', 'min:0'],
            'max_score' => ['required', 'numeric', 'gt:min_score', 'max:1000'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $unitId = $this->filled('education_unit_id') ? (int) $this->input('education_unit_id') : null;
                MasterDataScope::resolveTargetUnitId($this->user(), $unitId);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_score.required' => 'Batas minimum nilai wajib diisi.',
            'max_score.required' => 'Batas maksimum nilai wajib diisi.',
            'max_score.gt' => 'Batas maksimum harus lebih besar dari batas minimum.',
        ];
    }
}
