<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class GradeQueryBuilder
{
    /**
     * @return Builder<Grade>
     */
    public static function build(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        $query = Grade::query()->with([
            'student:id,nis,nisn,full_name,status',
            'educationUnit:id,code,name',
            'classroom:id,name,academic_year',
            'subject:id,code,name',
            'academicYear:id,name',
            'semester:id,type,name',
            'teacher:id,full_name',
        ]);

        if ($user->hasRole(UserRole::ADMIN_YAYASAN)) {
            $unitId = (string) $request->string('education_unit_id');
            if ($unitId !== '' && $unitId !== 'all') {
                $query->where('education_unit_id', (int) $unitId);
            }
        } elseif ($user->hasRole(UserRole::ADMIN_SEKOLAH)) {
            $query->where('education_unit_id', $user->education_unit_id ?? 0);
        } elseif ($user->hasRole(UserRole::GURU)) {
            $assignments = $user->resolveTeacherAssignments();

            if ($assignments->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function (Builder $subQuery) use ($assignments): void {
                    foreach ($assignments as $assignment) {
                        $subQuery->orWhere(function (Builder $pairQuery) use ($assignment): void {
                            $pairQuery->where('classroom_id', $assignment->classroom_id)
                                ->where('subject_id', $assignment->subject_id);
                        });
                    }
                });
            }
        } else {
            abort(403, 'Anda tidak memiliki hak akses ke daftar nilai.');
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

        $subjectId = (string) $request->string('subject_id');
        if ($subjectId !== '' && $subjectId !== 'all') {
            $query->where('subject_id', (int) $subjectId);
        }

        $academicYearId = (string) $request->string('academic_year_id');
        if ($academicYearId !== '' && $academicYearId !== 'all') {
            $query->where('academic_year_id', (int) $academicYearId);
        }

        $semesterId = (string) $request->string('semester_id');
        if ($semesterId !== '' && $semesterId !== 'all') {
            $query->where('semester_id', (int) $semesterId);
        }

        $passStatus = (string) $request->string('pass_status');
        if ($passStatus === 'passed') {
            $query->where('is_passed', true);
        } elseif ($passStatus === 'failed') {
            $query->where('is_passed', false);
        }

        $sortBy = (string) $request->string('sort_by', 'updated_at');
        $sortDir = strtolower((string) $request->string('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['final_score', 'is_passed', 'updated_at', 'created_at'];

        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'updated_at';
        }

        return $query->orderBy($sortBy, $sortDir);
    }
}
