<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\StudentRiskAssessment;
use App\Models\User;
use App\Services\MasterData\MdmRepository;

class RiskScoringPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $user->loadMissing('educationUnit');

            return $user->educationUnit !== null && $user->educationUnit->has_risk_analysis;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $this->guruHasEligibleScope($user);
        }

        return false;
    }

    public function viewAssessment(User $user, StudentRiskAssessment $assessment): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $user->loadMissing('educationUnit');

            return $user->educationUnit !== null
                && $user->educationUnit->has_risk_analysis
                && (int) $user->education_unit_id === (int) $assessment->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $assessment->classroom_id !== null
                && $user->canAccessClassroom($assessment->classroom_id);
        }

        return false;
    }

    public function runAnalysis(User $user, ?int $educationUnitId = null, ?int $classroomId = null): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            if ($educationUnitId !== null) {
                $repo = app(MdmRepository::class);
                $unit = $repo->isLiveMode()
                    ? $repo->findUnit($educationUnitId)
                    : EducationUnit::query()->find($educationUnitId);

                return $unit !== null && EducationUnit::levelSupportsRiskAnalysis($unit->level);
            }

            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $user->loadMissing('educationUnit');
            if ($user->educationUnit === null || ! $user->educationUnit->has_risk_analysis) {
                return false;
            }

            if ($educationUnitId !== null && (int) $educationUnitId !== (int) $user->education_unit_id) {
                return false;
            }

            return true;
        }

        if ($user->hasRole(UserRole::GURU)) {
            if (! $this->guruHasEligibleScope($user)) {
                return false;
            }

            // Guru tidak pernah boleh menjalankan analisis untuk seluruh unit/yayasan tanpa kelas spesifik.
            if ($educationUnitId !== null && $classroomId === null) {
                return false;
            }

            $assignedIds = $user->assignedClassroomIds();
            if ($assignedIds === []) {
                return false;
            }

            if ($classroomId !== null) {
                if (! in_array($classroomId, $assignedIds, true)) {
                    return false;
                }

                $repo = app(MdmRepository::class);
                $classroomUnit = $repo->isLiveMode()
                    ? $repo->findClassroom($classroomId)?->educationUnit
                    : Classroom::query()->with('educationUnit')->find($classroomId)?->educationUnit;

                return $classroomUnit !== null && EducationUnit::levelSupportsRiskAnalysis($classroomUnit->level);
            }

            $repo = app(MdmRepository::class);
            if ($repo->isLiveMode()) {
                return $repo->classrooms()
                    ->whereIn('id', $assignedIds)
                    ->contains(fn (Classroom $c): bool => (bool) $c->educationUnit?->has_risk_analysis);
            }

            return Classroom::query()
                ->whereIn('id', $assignedIds)
                ->whereHas('educationUnit', fn ($q) => $q->where('has_risk_analysis', true))
                ->exists();
        }

        return false;
    }

    private function guruHasEligibleScope(User $user): bool
    {
        $unit = $user->educationUnit ?? $user->resolveTeacher()?->educationUnit;
        if ($unit !== null && $unit->has_risk_analysis) {
            return true;
        }

        $assignedIds = $user->assignedClassroomIds();
        if ($assignedIds === []) {
            return false;
        }

        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            return $repo->classrooms()
                ->whereIn('id', $assignedIds)
                ->contains(fn (Classroom $c): bool => (bool) $c->educationUnit?->has_risk_analysis);
        }

        return Classroom::query()
            ->whereIn('id', $assignedIds)
            ->whereHas('educationUnit', fn ($q) => $q->where('has_risk_analysis', true))
            ->exists();
    }

    public function configureGlobal(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }
}
