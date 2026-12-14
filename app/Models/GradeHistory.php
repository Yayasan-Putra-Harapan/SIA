<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeHistory extends Model
{
    use HasFactory, ResolvesMdmRelations;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'grade_id',
        'student_id',
        'subject_id',
        'academic_year_id',
        'semester_id',
        'previous_score',
        'new_score',
        'previous_kkm',
        'new_kkm',
        'changed_by',
        'reason',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_score' => 'float',
            'new_score' => 'float',
            'previous_kkm' => 'float',
            'new_kkm' => 'float',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
