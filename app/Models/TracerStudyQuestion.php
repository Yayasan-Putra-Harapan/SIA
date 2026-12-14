<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TracerStudyQuestion extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tracer_study_period_id',
        'question_text',
        'question_type',
        'is_required',
        'sort_order',
        'category_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TracerStudyPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(TracerStudyPeriod::class, 'tracer_study_period_id');
    }

    /**
     * @return HasMany<TracerStudyOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(TracerStudyOption::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<TracerStudyAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(TracerStudyAnswer::class);
    }
}
