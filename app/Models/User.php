<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'master_data_id',
        'name',
        'username',
        'email',
        'password',
        'role_id',
        'education_unit_id',
        'is_active',
        'last_synced_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return HasOne<Teacher, $this>
     */
    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * @return HasOne<Alumnus, $this>
     */
    public function alumnus(): HasOne
    {
        return $this->hasOne(Alumnus::class);
    }

    public function roleEnum(): ?UserRole
    {
        $roleName = $this->role?->name;

        return $roleName !== null ? UserRole::tryFrom($roleName) : null;
    }

    public function roleSlug(): ?string
    {
        return $this->role?->name;
    }

    public function roleLabel(): string
    {
        return $this->role?->display_name ?? $this->roleEnum()?->label() ?? 'Pengguna';
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->roleSlug();

        if ($current === null) {
            return false;
        }

        foreach ($roles as $role) {
            $slug = $role instanceof UserRole ? $role->value : $role;

            if ($current === $slug) {
                return true;
            }
        }

        return false;
    }

    public function dashboardRoute(): string
    {
        return $this->roleEnum()?->dashboardRoute() ?? 'profile.edit';
    }

    public function canAccessEducationUnit(int $educationUnitId): bool
    {
        if ($this->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($this->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $this->education_unit_id === $educationUnitId;
        }

        return false;
    }

    /**
     * Daftar ID kelas yang diampu oleh Guru (penugasan mata pelajaran maupun wali kelas).
     *
     * @return array<int, int>
     */
    public function assignedClassroomIds(): array
    {
        $teacher = $this->teacher;
        if ($teacher === null) {
            return [];
        }

        $assignmentIds = $teacher->assignments()
            ->pluck('classroom_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $homeroomIds = Classroom::query()
            ->where('homeroom_teacher_id', $teacher->id)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($assignmentIds, $homeroomIds)));
    }

    public function canAccessClassroom(int $classroomId): bool
    {
        if ($this->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($this->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return Classroom::query()
                ->whereKey($classroomId)
                ->where('education_unit_id', $this->education_unit_id)
                ->exists();
        }

        if ($this->hasRole(UserRole::GURU)) {
            return in_array($classroomId, $this->assignedClassroomIds(), true);
        }

        if ($this->hasRole(UserRole::SISWA)) {
            return (int) $this->student?->classroom_id === $classroomId;
        }

        return false;
    }
}
