<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class StudentQueryBuilder
{
    public static function paginateFromMdm(Request $request, int $perPage = 10): LengthAwarePaginator
    {
        $filtered = self::filterCollectionFromMdm($request);
        $page = max(1, $request->integer('page', 1));
        $slice = $filtered->forPage($page, $perPage)->values();

        return (new LengthAwarePaginator(
            $slice,
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        ));
    }

    /**
     * @return Collection<int, Student>
     */
    public static function filterCollectionFromMdm(Request $request): Collection
    {
        /** @var User $user */
        $user = $request->user();
        $repo = app(MdmRepository::class);
        $students = $repo->students();

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $students = $students->where('education_unit_id', (int) $unitId);
            }
        } elseif ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $students = $students->where('education_unit_id', (int) ($user->education_unit_id ?? 0));
        } elseif ($user->hasRole(UserRole::GURU)) {
            $classroomIds = $user->assignedClassroomIds();
            $students = $classroomIds !== []
                ? $students->whereIn('classroom_id', $classroomIds)
                : collect();
        } else {
            abort(403, 'Anda tidak memiliki hak akses ke daftar siswa.');
        }

        $search = trim((string) $request->string('search'));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $students = $students->filter(fn (Student $s): bool => str_contains(mb_strtolower((string) $s->full_name), $needle)
                || str_contains(mb_strtolower((string) $s->nis), $needle)
                || str_contains(mb_strtolower((string) $s->nisn), $needle));
        }

        $classroomId = (string) $request->string('classroom_id');
        if ($classroomId !== '' && $classroomId !== 'all') {
            $students = $students->where('classroom_id', (int) $classroomId);
        }

        $academicYearId = (string) $request->string('entry_academic_year_id');
        if ($academicYearId !== '' && $academicYearId !== 'all') {
            $students = $students->where('entry_academic_year_id', (int) $academicYearId);
        }

        $status = (string) $request->string('status');
        if ($status !== '' && $status !== 'all') {
            $students = $students->where('status', $status);
        }

        $allowedSorts = ['full_name', 'nis', 'status', 'created_at'];
        $sortBy = (string) $request->string('sort_by', 'full_name');
        $sortDir = strtolower((string) $request->string('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'full_name';
        }

        return ($sortDir === 'desc'
            ? $students->sortByDesc($sortBy)
            : $students->sortBy($sortBy))->values();
    }
    /**
     * @return Builder<Student>
     */
    public static function build(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        $query = Student::query()->with([
            'educationUnit:id,code,name',
            'classroom:id,name,academic_year',
            'entryAcademicYear:id,name',
            'user:id,username,email,is_active',
        ]);

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }
        } elseif ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($user->hasRole(UserRole::GURU)) {
            $classroomIds = $user->teacher?->assignments()
                ->pluck('classroom_id')
                ->unique()
                ->values()
                ->all() ?? [];

            $query->whereIn('classroom_id', $classroomIds !== [] ? $classroomIds : [0]);
        } else {
            abort(403, 'Anda tidak memiliki hak akses ke daftar siswa.');
        }

        $search = trim((string) $request->string('search'));
        if ($search !== '') {
            $query->where(function (Builder $subQuery) use ($search): void {
                $subQuery->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        $classroomId = (string) $request->string('classroom_id');
        if ($classroomId !== '' && $classroomId !== 'all') {
            $query->where('classroom_id', (int) $classroomId);
        }

        $academicYearId = (string) $request->string('entry_academic_year_id');
        if ($academicYearId !== '' && $academicYearId !== 'all') {
            $query->where('entry_academic_year_id', (int) $academicYearId);
        }

        $status = (string) $request->string('status');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $allowedSorts = ['full_name', 'nis', 'status', 'created_at'];
        $sortBy = (string) $request->string('sort_by', 'full_name');
        $sortDir = strtolower((string) $request->string('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'full_name';
        }

        return $query->orderBy($sortBy, $sortDir);
    }
}
