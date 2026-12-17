<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TracerStudyPeriod;
use App\Models\User;

class TracerStudyPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::ALUMNI
        );
    }

    public function viewReport(User $user, TracerStudyPeriod $period): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return $period->education_unit_id === null
                || (int) $period->education_unit_id === (int) $user->education_unit_id;
        }

        return false;
    }

    public function manage(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }

    public function fill(User $user, TracerStudyPeriod $period): bool
    {
        $alumnus = $user->resolveAlumnus();
        if (! $user->hasRole(UserRole::ALUMNI) || $alumnus === null || ! $period->is_active) {
            return false;
        }

        return $period->appliesToAlumnus($alumnus);
    }
}
