<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\EducationUnit;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\User;

class ReportCardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::ADMIN_YAYASAN,
            UserRole::ADMIN_SEKOLAH,
            UserRole::GURU
        );
    }

    public function manageTemplate(User $user, EducationUnit $unit): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $unit->id;
        }

        return false;
    }

    public function viewStudentReport(User $user, Student $student, ?ReportCard $reportCard = null): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $student->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            return $student->classroom_id !== null && $user->canAccessClassroom($student->classroom_id);
        }

        if ($user->hasRole(UserRole::SISWA)) {
            return (int) $student->user_id === (int) $user->id
                && $reportCard !== null
                && $reportCard->isPublished();
        }

        if ($user->hasRole(UserRole::ALUMNI)) {
            $alumnusStudentId = $user->alumnus?->student_id;

            return $alumnusStudentId !== null
                && (int) $alumnusStudentId === (int) $student->id
                && $reportCard !== null
                && $reportCard->isPublished();
        }

        return false;
    }

    public function editNotes(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $student->education_unit_id;
        }

        if ($user->hasRole(UserRole::GURU)) {
            $teacher = $user->resolveTeacher();
            if ($student->classroom_id === null || $teacher === null) {
                return false;
            }

            $teacherId = (int) $teacher->id;
            $isHomeroomColumn = (int) $student->classroom?->homeroom_teacher_id === $teacherId;
            $isHomeroomAssignment = $user->resolveTeacherAssignments()
                ->contains(fn ($a): bool => (int) $a->classroom_id === (int) $student->classroom_id && (bool) $a->is_homeroom);

            return $isHomeroomColumn || $isHomeroomAssignment;
        }

        return false;
    }

    public function publish(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            return (int) $user->education_unit_id === (int) $student->education_unit_id;
        }

        return false;
    }

    public function manageExtracurricular(User $user, int $educationUnitId): bool
    {
        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            return true;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH, UserRole::GURU)) {
            return (int) $user->education_unit_id === $educationUnitId;
        }

        return false;
    }
}
