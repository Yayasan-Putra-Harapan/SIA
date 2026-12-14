<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use App\Enums\PromotionDecision;
use App\Enums\ReportCardStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportCard extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_id',
        'education_unit_id',
        'classroom_id',
        'academic_year_id',
        'semester_id',
        'report_card_template_id',
        'template_version',
        'phase_label',
        'homeroom_teacher_name',
        'homeroom_notes',
        'homeroom_recommendation',
        'other_notes',
        'promotion_status',
        'promotion_note',
        'status',
        'completeness_details',
        'version',
        'published_snapshot',
        'is_test_data',
        'published_at',
        'published_by',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_version' => 'integer',
            'completeness_details' => 'array',
            'version' => 'integer',
            'published_snapshot' => 'array',
            'is_test_data' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @return BelongsTo<Semester, $this>
     */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /**
     * @return BelongsTo<ReportCardTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportCardTemplate::class, 'report_card_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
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
     * @return HasMany<ReportCardHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(ReportCardHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function statusEnum(): ReportCardStatus
    {
        return ReportCardStatus::tryFrom((string) $this->status) ?? ReportCardStatus::BELUM_LENGKAP;
    }

    public function promotionEnum(): PromotionDecision
    {
        return PromotionDecision::tryFrom((string) $this->promotion_status) ?? PromotionDecision::BELUM_DITETAPKAN;
    }

    public function isPublished(): bool
    {
        return $this->status === ReportCardStatus::DITERBITKAN->value;
    }
}
