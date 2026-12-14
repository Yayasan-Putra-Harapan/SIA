<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::GURU
        );
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $student->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU) && $student->classroom_id !== null) {
            return $user->canAccessClassroom($student->classroom_id);
        }

        if ($user->hasRole(UserRole::SISWA)) {
            return (int) $student->user_id === (int) $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function update(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $student->education_unit_id;
        }

        return false;
    }

    public function manageAccount(User $user, Student $student): bool
    {
        return $this->update($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->update($user, $student);
    }
}
