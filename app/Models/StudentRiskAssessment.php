<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentRiskAssessment extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'risk_analysis_run_id',
        'student_id',
        'education_unit_id',
        'classroom_id',
        'academic_year_id',
        'semester_id',
        'previous_semester_id',
        'version_number',
        'is_current',
        'analysis_status',
        'missing_criteria',
        'missing_notes',
        'c1_value',
        'c2_value',
        'c3_value',
        'c4_value',
        'n1_value',
        'n2_value',
        'n3_value',
        'n4_value',
        'w1_value',
        'w2_value',
        'w3_value',
        'w4_value',
        'contrib_c1',
        'contrib_c2',
        'contrib_c3',
        'contrib_c4',
        'risk_score',
        'risk_category',
        'explanation',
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
            'version_number' => 'integer',
            'is_current' => 'boolean',
            'missing_criteria' => 'array',
            'missing_notes' => 'array',
            'c1_value' => 'float',
            'c2_value' => 'float',
            'c3_value' => 'float',
            'c4_value' => 'float',
            'n1_value' => 'float',
            'n2_value' => 'float',
            'n3_value' => 'float',
            'n4_value' => 'float',
            'w1_value' => 'float',
            'w2_value' => 'float',
            'w3_value' => 'float',
            'w4_value' => 'float',
            'contrib_c1' => 'float',
            'contrib_c2' => 'float',
            'contrib_c3' => 'float',
            'contrib_c4' => 'float',
            'risk_score' => 'float',
            'is_test_data' => 'boolean',
            'analyzed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RiskAnalysisRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(RiskAnalysisRun::class, 'risk_analysis_run_id');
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

    public function categoryLabel(): string
    {
        return match ($this->risk_category) {
            'rendah' => 'Risiko Rendah',
            'sedang' => 'Risiko Sedang',
            'tinggi' => 'Risiko Tinggi',
            default => 'Data Belum Lengkap',
        };
    }
}
