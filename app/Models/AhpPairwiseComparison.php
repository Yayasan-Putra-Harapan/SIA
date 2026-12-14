<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhpPairwiseComparison extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ahp_assessment_id',
        'row_criterion_code',
        'col_criterion_code',
        'preferred_side',
        'saaty_scale',
        'numeric_value',
        'reciprocal_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'saaty_scale' => 'integer',
            'numeric_value' => 'float',
            'reciprocal_value' => 'float',
        ];
    }

    /**
     * @return BelongsTo<AhpAssessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(AhpAssessment::class, 'ahp_assessment_id');
    }
}
