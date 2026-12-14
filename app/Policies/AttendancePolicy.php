<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\User;
use App\Services\MasterData\MdmRepository;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::GURU
        );
    }

    public function view(User $user, Attendance $attendance): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $attendance->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $user->canAccessClassroom($attendance->classroom_id);
        }

        if ($user->hasRole(UserRole::SISWA)) {
            return (int) $attendance->student?->user_id === (int) $user->id;
        }

        return false;
    }

    public function manageForClassroom(User $user, int $classroomId): bool
    {
        $repo = app(MdmRepository::class);
        $classroom = $repo->isLiveMode() ? $repo->findClassroom($classroomId) : Classroom::query()->find($classroomId);
        if ($classroom === null) {
            return false;
        }

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $classroom->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $user->canAccessClassroom($classroomId);
        }

        return false;
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return $this->manageForClassroom($user, $attendance->classroom_id);
    }

    public function manageHolidays(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }
}
