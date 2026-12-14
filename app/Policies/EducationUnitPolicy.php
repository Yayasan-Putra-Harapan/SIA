<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\EducationUnit;
use App\Models\User;

class EducationUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function view(User $user, EducationUnit $educationUnit): bool
    {
        return $user->canAccessEducationUnit($educationUnit->id);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }

    public function update(User $user, EducationUnit $educationUnit): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $educationUnit->id;
        }

        return false;
    }

    public function toggleActive(User $user, EducationUnit $educationUnit): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }
}
