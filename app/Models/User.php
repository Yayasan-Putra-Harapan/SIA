<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\ResolvesMdmRelations;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use ResolvesMdmRelations;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'master_data_id',
        'sso_sub',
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

    public function resolveTeacher(): ?Teacher
    {
        if ($this->relationLoaded('teacher')) {
            return $this->getRelation('teacher');
        }

        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            $teacher = $repo->findTeacherByUserId((int) $this->id);
            $this->setRelation('teacher', $teacher);

            return $teacher;
        }

        return $this->teacher;
    }

    public function resolveStudent(): ?Student
    {
        if ($this->relationLoaded('student')) {
            return $this->getRelation('student');
        }

        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            $student = $repo->findStudentByUserId((int) $this->id);
            $this->setRelation('student', $student);

            return $student;
        }

        return $this->student;
    }

    public function resolveAlumnus(): ?Alumnus
    {
        if ($this->relationLoaded('alumnus')) {
            $loaded = $this->getRelation('alumnus');
            if ($loaded !== null) {
                return $loaded;
            }
        }

        $alumnus = Alumnus::query()->where('user_id', (int) $this->id)->first();
        if ($alumnus === null && $this->hasRole(UserRole::ALUMNI) && app(MdmRepository::class)->isLiveMode()) {
            $alumnus = app(\App\Services\AlumniMdmSyncService::class)->syncForUser($this);
        }

        $this->setRelation('alumnus', $alumnus);

        return $alumnus;
    }

    /**
     * @return Collection<int, TeacherAssignment>
     */
    public function resolveTeacherAssignments(): Collection
    {
        $teacher = $this->resolveTeacher();
        if ($teacher === null) {
            return collect();
        }

        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            if ($teacher->relationLoaded('assignments')) {
                return $teacher->getRelation('assignments');
            }

            return $repo->teacherAssignments()
                ->where('teacher_id', (int) $teacher->id)
                ->values();
        }

        return $teacher->assignments()->get(['id', 'teacher_id', 'classroom_id', 'subject_id', 'is_homeroom']);
    }

    /**
     * Daftar ID kelas yang diampu oleh Guru (penugasan mata pelajaran maupun wali kelas).
     *
     * @return array<int, int>
     */
    public function assignedClassroomIds(): array
    {
        $teacher = $this->resolveTeacher();
        if ($teacher === null) {
            return [];
        }

        $assignmentIds = $this->resolveTeacherAssignments()
            ->pluck('classroom_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $repo = app(MdmRepository::class);
        $homeroomIds = $repo->isLiveMode()
            ? $repo->classrooms()
                ->where('homeroom_teacher_id', (int) $teacher->id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : Classroom::query()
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
            $repo = app(MdmRepository::class);
            if ($repo->isLiveMode()) {
                $classroom = $repo->findClassroom($classroomId);

                return $classroom !== null && (int) $classroom->education_unit_id === (int) $this->education_unit_id;
            }

            return Classroom::query()
                ->whereKey($classroomId)
                ->where('education_unit_id', $this->education_unit_id)
                ->exists();
        }

        if ($this->hasRole(UserRole::GURU)) {
            return in_array($classroomId, $this->assignedClassroomIds(), true);
        }

        if ($this->hasRole(UserRole::SISWA)) {
            return (int) $this->resolveStudent()?->classroom_id === $classroomId;
        }

        return false;
    }
}
