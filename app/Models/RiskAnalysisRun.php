<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskAnalysisRun extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'scope_type',
        'education_unit_id',
        'classroom_id',
        'student_id',
        'academic_year_id',
        'semester_id',
        'previous_semester_id',
        'ahp_final_configuration_id',
        'risk_normalization_config_id',
        'ahp_weights_snapshot',
        'normalization_snapshot',
        'total_targeted',
        'completed_count',
        'incomplete_count',
        'is_test_data',
        'analyzed_by',
        'analyzed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ahp_weights_snapshot' => 'array',
            'normalization_snapshot' => 'array',
            'total_targeted' => 'integer',
            'completed_count' => 'integer',
            'incomplete_count' => 'integer',
            'is_test_data' => 'boolean',
            'analyzed_at' => 'datetime',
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
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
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
     * @return BelongsTo<Semester, $this>
     */
    public function previousSemester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'previous_semester_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function analyzedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analyzed_by');
    }

    /**
     * @return HasMany<StudentRiskAssessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(StudentRiskAssessment::class);
    }
}
