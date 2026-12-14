<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\User;

class AlumnusPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function view(User $user, Alumnus $alumnus): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $alumnus->education_unit_id;
        }

        if ($user->hasRole(UserRole::ALUMNI)) {
            return (int) $alumnus->user_id === (int) $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function update(User $user, Alumnus $alumnus): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $alumnus->education_unit_id;
        }

        if ($user->hasRole(UserRole::ALUMNI)) {
            return (int) $alumnus->user_id === (int) $user->id;
        }

        return false;
    }

    public function manageAccount(User $user, Alumnus $alumnus): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $alumnus->education_unit_id;
        }

        return false;
    }
}
