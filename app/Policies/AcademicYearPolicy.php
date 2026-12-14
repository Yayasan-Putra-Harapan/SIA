<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\User;

class AcademicYearPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function view(User $user, AcademicYear $academicYear): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return $academicYear->education_unit_id === null
                || (int) $academicYear->education_unit_id === (int) $user->education_unit_id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function update(User $user, AcademicYear $academicYear): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $academicYear->education_unit_id === (int) $user->education_unit_id;
        }

        return false;
    }

    public function activate(User $user, AcademicYear $academicYear): bool
    {
        return $this->update($user, $academicYear);
    }

    public function delete(User $user, AcademicYear $academicYear): bool
    {
        return $this->update($user, $academicYear);
    }
}
