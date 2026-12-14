<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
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
            $repo = app(MdmRepository::class);
            $exists = $repo->isLiveMode()
                ? ($requestedUnitId !== null && $repo->findUnit($requestedUnitId) !== null)
                : ($requestedUnitId !== null && EducationUnit::query()->whereKey($requestedUnitId)->exists());

            if ($requestedUnitId === null || ! $exists) {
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
        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            $units = $repo->units()->sortBy('id')->values();
            if (! self::isFoundationAdmin($user)) {
                $unitId = (int) ($user->education_unit_id ?? 0);
                $units = $units->filter(fn (EducationUnit $u): bool => (int) $u->id === $unitId)->values();
            }

            return new Collection($units->all());
        }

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
        $repo = app(MdmRepository::class);
        if ($repo->isLiveMode()) {
            $years = $repo->academicYears()
                ->sortByDesc(fn (AcademicYear $y): string => ((int) $y->is_active) . '-' . $y->name)
                ->values();

            if (! self::isFoundationAdmin($user)) {
                $unitId = (int) ($user->education_unit_id ?? 0);
                $years = $years->filter(fn (AcademicYear $y): bool => $y->education_unit_id === null || (int) $y->education_unit_id === $unitId)->values();
            }

            return new Collection($years->all());
        }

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
