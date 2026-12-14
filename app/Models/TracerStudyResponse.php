<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TracerStudyResponse extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tracer_study_period_id',
        'alumnus_id',
        'status',
        'allow_revision',
        'submitted_at',
        'revision_granted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allow_revision' => 'boolean',
            'submitted_at' => 'datetime',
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
     * @return BelongsTo<Alumnus, $this>
     */
    public function alumnus(): BelongsTo
    {
        return $this->belongsTo(Alumnus::class);
    }

    /**
     * @return HasMany<TracerStudyAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(TracerStudyAnswer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisionGrantedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revision_granted_by');
    }
}
