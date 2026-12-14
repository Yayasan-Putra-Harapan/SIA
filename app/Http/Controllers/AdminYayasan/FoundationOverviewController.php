<?php

namespace App\Http\Controllers\AdminYayasan;

use App\Http\Controllers\Controller;
use App\Models\Alumnus;
use App\Models\EducationUnit;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Inertia\Inertia;
use Inertia\Response;

class FoundationOverviewController extends Controller
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}

    public function units(): Response
    {
        if ($this->mdmRepository->isLiveMode()) {
            $teachersByUnit = $this->mdmRepository->teachers()->groupBy('education_unit_id');
            $studentsByUnit = $this->mdmRepository->students()->groupBy('education_unit_id');
            $classesByUnit = $this->mdmRepository->classrooms()->groupBy('education_unit_id');
            $alumniByUnit = Alumnus::query()
                ->selectRaw('education_unit_id, COUNT(*) as agg_count')
                ->groupBy('education_unit_id')
                ->pluck('agg_count', 'education_unit_id');

            $units = $this->mdmRepository->units()->sortBy('id')->values()->map(function (EducationUnit $unit) use ($teachersByUnit, $studentsByUnit, $classesByUnit, $alumniByUnit): EducationUnit {
                $unit->setAttribute('teachers_count', $teachersByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('students_count', $studentsByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('classrooms_count', $classesByUnit->get($unit->id, collect())->count());
                $unit->setAttribute('alumni_count', (int) ($alumniByUnit[$unit->id] ?? 0));

                return $unit;
            });
        } else {
            $units = EducationUnit::query()
                ->withCount(['teachers', 'students', 'classrooms', 'alumni'])
                ->orderBy('id')
                ->get();
        }

        return Inertia::render('admin-yayasan/units', [
            'units' => $units,
        ]);
    }

    public function users(): Response
    {
        if ($this->mdmRepository->isLiveMode()) {
            $mdmUsers = $this->mdmRepository->users();
            $localUsers = User::query()
                ->whereNull('master_data_id')
                ->with(['role:id,name,display_name', 'educationUnit:id,code,name'])
                ->orderBy('id')
                ->get(['id', 'name', 'username', 'email', 'role_id', 'education_unit_id', 'is_active', 'created_at']);

            $users = $mdmUsers->concat($localUsers)->values();
        } else {
            $users = User::query()
                ->with(['role:id,name,display_name', 'educationUnit:id,code,name'])
                ->orderBy('id')
                ->get(['id', 'name', 'username', 'email', 'role_id', 'education_unit_id', 'is_active', 'created_at']);
        }

        return Inertia::render('admin-yayasan/users', [
            'users' => $users,
        ]);
    }
}
