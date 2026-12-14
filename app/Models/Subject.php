<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use HasFactory, SoftDeletes, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'master_data_id',
        'education_unit_id',
        'code',
        'name',
        'subject_group',
        'default_kkm',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_kkm' => 'float',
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
     * @return HasMany<TeacherAssignment, $this>
     */
    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    /**
     * @return HasMany<SubjectKkm, $this>
     */
    public function kkmHistories(): HasMany
    {
        return $this->hasMany(SubjectKkm::class);
    }

    public function isUsedInAcademics(): bool
    {
        return $this->teacherAssignments()->exists() || $this->kkmHistories()->exists();
    }
}
