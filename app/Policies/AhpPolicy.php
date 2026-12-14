<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AhpEvaluator;
use App\Models\User;

class AhpPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN, UserRole::ADMIN_SEKOLAH);
    }

    public function viewEvaluator(User $user, AhpEvaluator $evaluator): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            if ($evaluator->education_unit_id !== null && $user->education_unit_id !== null) {
                return (int) $evaluator->education_unit_id === (int) $user->education_unit_id;
            }

            $user->loadMissing('educationUnit');

            return $user->educationUnit !== null
                && strtolower($user->educationUnit->level) === strtolower($evaluator->school_level);
        }

        return false;
    }

    public function manage(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }
}
