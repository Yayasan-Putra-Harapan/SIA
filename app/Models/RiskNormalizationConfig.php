<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskNormalizationConfig extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'version_number',
        'c1_min',
        'c1_max',
        'c2_min',
        'c2_max',
        'c2_is_research_approved',
        'c3_min',
        'c3_max',
        'c3_is_research_approved',
        'c4_min',
        'c4_max',
        'documentation_notes',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'c1_min' => 'float',
            'c1_max' => 'float',
            'c2_min' => 'float',
            'c2_max' => 'float',
            'c2_is_research_approved' => 'boolean',
            'c3_min' => 'float',
            'c3_max' => 'float',
            'c3_is_research_approved' => 'boolean',
            'c4_min' => 'float',
            'c4_max' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
