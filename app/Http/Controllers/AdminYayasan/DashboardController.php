<?php

namespace App\Http\Controllers\AdminYayasan;

use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\EducationUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardSummaryService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryService $summaryService,
        private readonly MdmRepository $mdmRepository
    ) {}

    public function __invoke(Request $request): Response
    {
        if ($this->mdmRepository->isLiveMode()) {
            $studentsByUnit = $this->mdmRepository->students()
                ->where('status', StudentStatus::AKTIF->value)
                ->groupBy('education_unit_id');
            $teachersByUnit = $this->mdmRepository->teachers()->groupBy('education_unit_id');
            $classesByUnit = $this->mdmRepository->classrooms()->groupBy('education_unit_id');

            $units = $this->mdmRepository->units()->sortBy('id')->values()->map(function (EducationUnit $unit) use ($teachersByUnit, $studentsByUnit, $classesByUnit): EducationUnit {
                $unit->setAttribute('teachers_count', $teachersByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('students_count', $studentsByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('classrooms_count', $classesByUnit->get($unit->id, collect())->count());

                return $unit;
            });

            $mdmUsers = $this->mdmRepository->users();
            $localUsers = User::query()->whereNull('master_data_id')->with('role')->get();
            $allUsers = $mdmUsers->concat($localUsers);
            $usersByRole = $allUsers->groupBy(fn (User $u): string => (string) ($u->role?->name ?? ''));

            $roles = Role::query()->orderBy('id')->get()->map(function (Role $role) use ($usersByRole): Role {
                $role->setAttribute('users_count', $usersByRole->get($role->name, collect())->count());

                return $role;
            });
        } else {
            $units = EducationUnit::query()
                ->withCount(['teachers', 'students', 'classrooms'])
                ->orderBy('id')
                ->get();

            $roles = Role::query()
                ->withCount('users')
                ->orderBy('id')
                ->get();
        }

        return Inertia::render('dashboards/admin-yayasan', [
            'units' => $units,
            'roleSummaries' => $roles,
            ...$this->summaryService->forAdminYayasan($request),
        ]);
    }
}
