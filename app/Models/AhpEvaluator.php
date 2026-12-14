<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AhpEvaluator extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'title',
        'school_level',
        'education_unit_id',
        'evaluator_name',
        'notes',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
     * @return HasMany<AhpAssessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(AhpAssessment::class)->orderByDesc('version_number');
    }

    /**
     * @return HasOne<AhpAssessment, $this>
     */
    public function currentAssessment(): HasOne
    {
        return $this->hasOne(AhpAssessment::class)->where('is_current', true)->latest('version_number');
    }
}
