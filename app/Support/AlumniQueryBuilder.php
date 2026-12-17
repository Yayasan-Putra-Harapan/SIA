<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AlumniQueryBuilder
{
    /**
     * @return Builder<Alumnus>
     */
    public static function build(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        $query = Alumnus::query()->with([
            'educationUnit:id,code,name,level',
            'user:id,name,username,email,is_active',
            'student:id,nis,nisn,full_name,status',
        ]);

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }
        } elseif ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } else {
            abort(403, 'Anda tidak memiliki hak akses ke pengelolaan data alumni.');
        }

        $search = trim((string) $request->string('search'));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%")
                    ->orWhere('graduation_year', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $graduationYear = trim((string) $request->string('graduation_year'));
        if ($graduationYear !== '' && $graduationYear !== 'all') {
            $query->where('graduation_year', $graduationYear);
        }

        $accountStatus = (string) $request->string('account_status', 'all');
        $repo = app(MdmRepository::class);
        if ($accountStatus === 'with_account') {
            $query->whereNotNull('user_id');
        } elseif ($accountStatus === 'without_account') {
            $query->whereNull('user_id');
        } elseif ($accountStatus === 'active') {
            if ($repo->isLiveMode()) {
                $activeIds = $repo->users()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $localIds = User::query()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $query->whereIn('user_id', array_unique(array_merge($activeIds, $localIds)) ?: [0]);
            } else {
                $query->whereHas('user', fn (Builder $u) => $u->where('is_active', true));
            }
        } elseif ($accountStatus === 'inactive') {
            if ($repo->isLiveMode()) {
                $inactiveIds = $repo->users()->where('is_active', false)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $localIds = User::query()->where('is_active', false)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $query->whereIn('user_id', array_unique(array_merge($inactiveIds, $localIds)) ?: [0]);
            } else {
                $query->whereHas('user', fn (Builder $u) => $u->where('is_active', false));
            }
        }

        return $query->orderByDesc('graduation_year')->orderBy('full_name');
    }
}
