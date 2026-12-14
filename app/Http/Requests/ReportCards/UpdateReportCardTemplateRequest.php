<?php

namespace App\Http\Requests\ReportCards;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReportCardTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'foundation_name' => ['required', 'string', 'max:180'],
            'school_name' => ['required', 'string', 'max:180'],
            'school_address' => ['nullable', 'string', 'max:500'],
            'school_phone' => ['nullable', 'string', 'max:60'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'report_title' => ['required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:180'],
            'issue_place' => ['required', 'string', 'max:100'],
            'issue_date' => ['nullable', 'date'],
            'principal_name' => ['nullable', 'string', 'max:150'],
            'principal_nip' => ['nullable', 'string', 'max:60'],
            'show_nisn' => ['boolean'],
            'show_birth_info' => ['boolean'],
            'show_gender' => ['boolean'],
            'show_phase' => ['boolean'],
            'show_student_address' => ['boolean'],
            'show_predicate' => ['boolean'],
            'show_grade_description' => ['boolean'],
            'show_subject_groups' => ['boolean'],
            'show_extracurricular' => ['boolean'],
            'show_attendance' => ['boolean'],
            'show_homeroom_notes' => ['boolean'],
            'show_promotion_decision' => ['boolean'],
            'show_parent_signature' => ['boolean'],
            'predicate_rules' => ['nullable', 'array', 'min:1'],
            'predicate_rules.*.min' => ['required', 'numeric', 'min:0', 'max:100'],
            'predicate_rules.*.max' => ['required', 'numeric', 'min:0', 'max:100'],
            'predicate_rules.*.grade' => ['required', 'string', 'max:10'],
            'predicate_rules.*.label' => ['required', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'subjects' => ['nullable', 'array'],
            'subjects.*.subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'subjects.*.subject_group' => ['nullable', 'string', 'max:120'],
            'subjects.*.sort_order' => ['required', 'integer', 'min:1', 'max:999'],
            'subjects.*.is_included' => ['boolean'],
            'subjects.*.custom_description_template' => ['nullable', 'string', 'max:500'],
        ];
    }
}
