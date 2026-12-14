<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClassSchedule;
use App\Models\User;

class ClassSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::GURU,
            UserRole::SISWA
        );
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function update(User $user, ClassSchedule $schedule): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $schedule->education_unit_id;
        }

        return false;
    }

    public function delete(User $user, ClassSchedule $schedule): bool
    {
        return $this->update($user, $schedule);
    }
}
