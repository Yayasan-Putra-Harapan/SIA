<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use App\Enums\StudentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use HasFactory, SoftDeletes, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'master_data_id',
        'user_id',
        'education_unit_id',
        'classroom_id',
        'entry_academic_year_id',
        'full_name',
        'nis',
        'nisn',
        'gender',
        'birth_place',
        'birth_date',
        'religion',
        'address',
        'phone',
        'email',
        'photo_path',
        'status',
        'enrolled_at',
        'left_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'enrolled_at' => 'date:Y-m-d',
            'left_at' => 'date:Y-m-d',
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
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function entryAcademicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'entry_academic_year_id');
    }

    /**
     * @return HasOne<StudentGuardian, $this>
     */
    public function guardian(): HasOne
    {
        return $this->hasOne(StudentGuardian::class);
    }

    /**
     * @return HasMany<StudentStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(StudentStatusHistory::class)->orderByDesc('created_at');
    }

    /**
     * @return HasOne<Alumnus, $this>
     */
    public function alumnus(): HasOne
    {
        return $this->hasOne(Alumnus::class);
    }

    /**
     * @return HasMany<StudentExtracurricular, $this>
     */
    public function extracurricularRecords(): HasMany
    {
        return $this->hasMany(StudentExtracurricular::class);
    }

    /**
     * @return HasMany<StudentProfileChangeRequest, $this>
     */
    public function profileChangeRequests(): HasMany
    {
        return $this->hasMany(StudentProfileChangeRequest::class)->orderByDesc('created_at');
    }

    public function statusEnum(): StudentStatus
    {
        return StudentStatus::tryFrom((string) $this->status) ?? StudentStatus::AKTIF;
    }

    public function statusLabel(): string
    {
        return $this->statusEnum()->label();
    }

    public function isHistoricalProtected(): bool
    {
        return $this->statusEnum()->isHistoricalProtected() || $this->statusHistories()->exists();
    }
}
