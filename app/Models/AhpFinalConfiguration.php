<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhpFinalConfiguration extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'status',
        'combination_method',
        'source_assessment_ids',
        'adopted_weights',
        'methodology_notes',
        'configured_by',
        'configured_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_assessment_ids' => 'array',
            'adopted_weights' => 'array',
            'configured_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function configuredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'configured_by');
    }
}
