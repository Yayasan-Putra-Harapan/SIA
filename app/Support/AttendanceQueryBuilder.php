<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AttendanceQueryBuilder
{
    /**
     * @return Builder<Attendance>
     */
    public static function build(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        $query = Attendance::query()->with([
            'student:id,nis,nisn,full_name,status',
            'educationUnit:id,code,name',
            'classroom:id,name,academic_year',
            'academicYear:id,name',
            'semester:id,type,name',
            'teacher:id,full_name',
            'recordedByUser:id,name',
        ]);

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }
        } elseif ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($user->hasRole(UserRole::GURU)) {
            $classroomIds = $user->assignedClassroomIds();
            $query->whereIn('classroom_id', $classroomIds !== [] ? $classroomIds : [0]);
        } else {
            abort(403, 'Anda tidak memiliki hak akses ke daftar absensi.');
        }

        $search = trim((string) $request->string('search'));
        if ($search !== '') {
            $repo = app(MdmRepository::class);
            if ($repo->isLiveMode()) {
                $needle = mb_strtolower($search);
                $matchingIds = $repo->students()
                    ->filter(fn (Student $s): bool => str_contains(mb_strtolower((string) $s->full_name), $needle)
                        || str_contains(mb_strtolower((string) $s->nis), $needle)
                        || str_contains(mb_strtolower((string) $s->nisn), $needle))
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
                $query->whereIn('student_id', $matchingIds !== [] ? $matchingIds : [0]);
            } else {
                $query->whereHas('student', function (Builder $studentQuery) use ($search): void {
                    $studentQuery->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            }
        }

        $classroomId = (string) $request->string('classroom_id');
        if ($classroomId !== '' && $classroomId !== 'all') {
            $query->where('classroom_id', (int) $classroomId);
        }

        $academicYearId = (string) $request->string('academic_year_id');
        if ($academicYearId !== '' && $academicYearId !== 'all') {
            $query->where('academic_year_id', (int) $academicYearId);
        }

        $semesterId = (string) $request->string('semester_id');
        if ($semesterId !== '' && $semesterId !== 'all') {
            $query->where('semester_id', (int) $semesterId);
        }

        $status = (string) $request->string('status');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $dateFrom = trim((string) $request->string('date_from'));
        if ($dateFrom !== '') {
            $query->whereDate('attendance_date', '>=', $dateFrom);
        }

        $dateTo = trim((string) $request->string('date_to'));
        if ($dateTo !== '') {
            $query->whereDate('attendance_date', '<=', $dateTo);
        }

        $sortBy = (string) $request->string('sort_by', 'attendance_date');
        $sortDir = strtolower((string) $request->string('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['attendance_date', 'status', 'updated_at'];

        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'attendance_date';
        }

        return $query->orderBy($sortBy, $sortDir)->orderByDesc('id');
    }
}
