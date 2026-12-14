<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhpPriorityWeight extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ahp_assessment_id',
        'criterion_code',
        'weight',
        'percentage',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'float',
            'percentage' => 'float',
            'sort_order' => 'integer',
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
