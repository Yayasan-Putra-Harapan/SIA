<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportCardTemplate extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'template_key',
        'education_unit_id',
        'school_level',
        'name',
        'version_number',
        'is_active',
        'foundation_name',
        'school_name',
        'school_address',
        'school_phone',
        'logo_path',
        'report_title',
        'subtitle',
        'issue_place',
        'issue_date',
        'principal_name',
        'principal_nip',
        'show_nisn',
        'show_birth_info',
        'show_gender',
        'show_phase',
        'show_student_address',
        'show_predicate',
        'show_grade_description',
        'show_subject_groups',
        'show_extracurricular',
        'show_attendance',
        'show_homeroom_notes',
        'show_promotion_decision',
        'show_parent_signature',
        'predicate_rules',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_active' => 'boolean',
            'issue_date' => 'date:Y-m-d',
            'show_nisn' => 'boolean',
            'show_birth_info' => 'boolean',
            'show_gender' => 'boolean',
            'show_phase' => 'boolean',
            'show_student_address' => 'boolean',
            'show_predicate' => 'boolean',
            'show_grade_description' => 'boolean',
            'show_subject_groups' => 'boolean',
            'show_extracurricular' => 'boolean',
            'show_attendance' => 'boolean',
            'show_homeroom_notes' => 'boolean',
            'show_promotion_decision' => 'boolean',
            'show_parent_signature' => 'boolean',
            'predicate_rules' => 'array',
        ];
    }

    /**
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return HasMany<ReportCardTemplateSubject, $this>
     */
    public function templateSubjects(): HasMany
    {
        return $this->hasMany(ReportCardTemplateSubject::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ReportCard, $this>
     */
    public function reportCards(): HasMany
    {
        return $this->hasMany(ReportCard::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return list<array{min: float, max: float, grade: string, label: string}>
     */
    public static function defaultPredicateRules(): array
    {
        return [
            ['min' => 90.0, 'max' => 100.0, 'grade' => 'A', 'label' => 'Sangat Baik'],
            ['min' => 80.0, 'max' => 89.99, 'grade' => 'B', 'label' => 'Baik'],
            ['min' => 70.0, 'max' => 79.99, 'grade' => 'C', 'label' => 'Cukup'],
            ['min' => 0.0, 'max' => 69.99, 'grade' => 'D', 'label' => 'Perlu Bimbingan'],
        ];
    }
}
