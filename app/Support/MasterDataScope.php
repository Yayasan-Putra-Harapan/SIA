<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class MasterDataScope
{
    public static function isFoundationAdmin(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN_YAYASAN);
    }

    public static function resolveTargetUnitId(User $user, ?int $requestedUnitId): int
    {
        if (self::isFoundationAdmin($user)) {
            if ($requestedUnitId === null || ! EducationUnit::query()->whereKey($requestedUnitId)->exists()) {
                abort(422, 'Unit pendidikan wajib dipilih.');
            }

            return $requestedUnitId;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            if ($user->education_unit_id === null) {
                abort(403, 'Akun Admin Sekolah belum terhubung ke unit pendidikan.');
            }

            if ($requestedUnitId !== null && $requestedUnitId !== (int) $user->education_unit_id) {
                abort(403, 'Anda tidak memiliki hak akses ke unit pendidikan lain.');
            }

            return (int) $user->education_unit_id;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk mengelola data master.');
    }

    public static function resolveNullableUnitIdForAcademicYear(User $user, ?int $requestedUnitId): ?int
    {
        if (self::isFoundationAdmin($user)) {
            return $requestedUnitId;
        }

        if ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            if ($user->education_unit_id === null) {
                abort(403, 'Akun Admin Sekolah belum terhubung ke unit pendidikan.');
            }

            if ($requestedUnitId !== null && $requestedUnitId !== (int) $user->education_unit_id) {
                abort(403, 'Anda tidak dapat mengelola tahun ajaran milik unit pendidikan lain.');
            }

            return (int) $user->education_unit_id;
        }

        abort(403);
    }

    /**
     * @return Collection<int, EducationUnit>
     */
    public static function accessibleUnits(User $user): Collection
    {
        $query = EducationUnit::query()->orderBy('id');

        if (! self::isFoundationAdmin($user)) {
            $query->whereKey($user->education_unit_id ?? 0);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, AcademicYear>
     */
    public static function accessibleAcademicYears(User $user): Collection
    {
        $query = AcademicYear::query()
            ->with('educationUnit:id,code,name')
            ->orderByDesc('is_active')
            ->orderByDesc('name');

        if (! self::isFoundationAdmin($user)) {
            $unitId = $user->education_unit_id ?? 0;
            $query->where(function ($subQuery) use ($unitId): void {
                $subQuery->whereNull('education_unit_id')
                    ->orWhere('education_unit_id', $unitId);
            });
        }

        return $query->get();
    }
}
