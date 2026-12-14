<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TracerStudyPeriod extends Model
{
    use HasFactory, SoftDeletes, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'description',
        'education_unit_id',
        'target_graduation_years',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_graduation_years' => 'array',
            'starts_at' => 'date:Y-m-d',
            'ends_at' => 'date:Y-m-d',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<TracerStudyQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(TracerStudyQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<TracerStudyResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(TracerStudyResponse::class);
    }

    public function appliesToAlumnus(Alumnus $alumnus): bool
    {
        if (
            $this->education_unit_id !== null
            && (int) $this->education_unit_id !== (int) $alumnus->education_unit_id
        ) {
            return false;
        }

        $targetYears = $this->target_graduation_years;
        if (is_array($targetYears) && count($targetYears) > 0) {
            return in_array((string) $alumnus->graduation_year, array_map('strval', $targetYears), true);
        }

        return true;
    }
}
