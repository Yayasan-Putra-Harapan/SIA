<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Alumnus extends Model
{
    use HasFactory, SoftDeletes, ResolvesMdmRelations;

    protected $table = 'alumni';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'student_id',
        'education_unit_id',
        'nis',
        'nisn',
        'full_name',
        'gender',
        'birth_place',
        'birth_date',
        'phone',
        'email',
        'entry_year',
        'graduation_year',
        'last_class_name',
        'education_history',
        'current_activity',
        'job_title',
        'institution_name',
        'alumni_status',
        'address',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return HasMany<LegalizationRequest, $this>
     */
    public function legalizationRequests(): HasMany
    {
        return $this->hasMany(LegalizationRequest::class)->orderByDesc('submitted_at');
    }

    /**
     * @return HasMany<AlumniProfileChangeRequest, $this>
     */
    public function profileChangeRequests(): HasMany
    {
        return $this->hasMany(AlumniProfileChangeRequest::class)->orderByDesc('created_at');
    }

    /**
     * @return HasMany<TracerStudyResponse, $this>
     */
    public function tracerStudyResponses(): HasMany
    {
        return $this->hasMany(TracerStudyResponse::class);
    }
}
