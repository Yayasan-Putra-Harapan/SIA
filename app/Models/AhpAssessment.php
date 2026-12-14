<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AhpAssessment extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ahp_evaluator_id',
        'version_number',
        'assessment_date',
        'evaluator_name_snapshot',
        'notes',
        'is_test_data',
        'is_current',
        'lambda_max',
        'consistency_index',
        'random_index',
        'consistency_ratio',
        'is_consistent',
        'matrix_snapshot',
        'column_sums_snapshot',
        'normalized_snapshot',
        'weights_snapshot',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'assessment_date' => 'date:Y-m-d',
            'is_test_data' => 'boolean',
            'is_current' => 'boolean',
            'lambda_max' => 'float',
            'consistency_index' => 'float',
            'random_index' => 'float',
            'consistency_ratio' => 'float',
            'is_consistent' => 'boolean',
            'matrix_snapshot' => 'array',
            'column_sums_snapshot' => 'array',
            'normalized_snapshot' => 'array',
            'weights_snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AhpEvaluator, $this>
     */
    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(AhpEvaluator::class, 'ahp_evaluator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<AhpPairwiseComparison, $this>
     */
    public function comparisons(): HasMany
    {
        return $this->hasMany(AhpPairwiseComparison::class);
    }

    /**
     * @return HasMany<AhpPriorityWeight, $this>
     */
    public function priorityWeights(): HasMany
    {
        return $this->hasMany(AhpPriorityWeight::class)->orderBy('sort_order');
    }
}
