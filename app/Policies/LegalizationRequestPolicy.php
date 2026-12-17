<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\LegalizationRequest;
use App\Models\User;

class LegalizationRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::ALUMNI
        );
    }

    public function view(User $user, LegalizationRequest $legalizationRequest): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $legalizationRequest->education_unit_id;
        }

        if ($user->hasRole(UserRole::ALUMNI)) {
            return (int) $legalizationRequest->alumnus?->user_id === (int) $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::ALUMNI) && $user->resolveAlumnus() !== null;
    }

    public function process(User $user, LegalizationRequest $legalizationRequest): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $legalizationRequest->education_unit_id;
        }

        return false;
    }

    public function downloadFile(User $user, LegalizationRequest $legalizationRequest): bool
    {
        return $this->view($user, $legalizationRequest);
    }

    public function manageDocumentTypes(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }
}
