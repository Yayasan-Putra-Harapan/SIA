<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use App\Services\MasterData\MdmRepository;

class GradePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::GURU
        );
    }

    public function view(User $user, Grade $grade): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $grade->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $user->canAccessClassroom($grade->classroom_id);
        }

        if ($user->hasRole(UserRole::SISWA)) {
            return (int) $grade->student?->user_id === (int) $user->id;
        }

        return false;
    }

    public function manageForAssignment(User $user, int $classroomId, int $subjectId): bool
    {
        $repo = app(MdmRepository::class);
        $classroom = $repo->isLiveMode() ? $repo->findClassroom($classroomId) : Classroom::query()->find($classroomId);
        $subject = $repo->isLiveMode() ? $repo->findSubject($subjectId) : Subject::query()->find($subjectId);

        if ($classroom === null || $subject === null) {
            return false;
        }

        if ((int) $classroom->education_unit_id !== (int) $subject->education_unit_id) {
            return false;
        }

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $classroom->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $user->resolveTeacherAssignments()
                ->contains(fn ($a): bool => (int) $a->classroom_id === $classroomId && (int) $a->subject_id === $subjectId);
        }

        return false;
    }

    public function update(User $user, Grade $grade): bool
    {
        return $this->manageForAssignment($user, $grade->classroom_id, $grade->subject_id);
    }

    public function configure(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }
}
