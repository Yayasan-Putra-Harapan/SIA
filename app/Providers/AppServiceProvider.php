<?php

namespace App\Providers;

use App\Auth\MdmUserProvider;
use App\Models\AcademicYear;
use App\Models\AhpEvaluator;
use App\Models\Alumnus;
use App\Models\Attendance;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\Grade;
use App\Models\LegalizationRequest;
use App\Models\ReportCard;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TracerStudyPeriod;
use App\Policies\AcademicYearPolicy;
use App\Policies\AhpPolicy;
use App\Policies\AlumnusPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\ClassroomPolicy;
use App\Policies\EducationUnitPolicy;
use App\Policies\GradePolicy;
use App\Policies\LegalizationRequestPolicy;
use App\Policies\ReportCardPolicy;
use App\Policies\RiskScoringPolicy;
use App\Policies\StudentPolicy;
use App\Policies\SubjectPolicy;
use App\Policies\TeacherPolicy;
use App\Policies\TracerStudyPeriodPolicy;
use App\Services\MasterData\MdmRepository;
use App\Validation\MdmPresenceVerifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MdmRepository::class);

        $this->app->extend('validation.presence', function ($verifier, $app) {
            return new MdmPresenceVerifier($app['db'], $app->make(MdmRepository::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Auth::provider('mdm', function ($app, array $config): MdmUserProvider {
            return new MdmUserProvider(
                $app['hash'],
                $config['model'],
                $app->make(MdmRepository::class)
            );
        });

        $this->registerMdmRouteBindings();

        Gate::policy(EducationUnit::class, EducationUnitPolicy::class);
        Gate::policy(AhpEvaluator::class, AhpPolicy::class);
        Gate::policy(AcademicYear::class, AcademicYearPolicy::class);
        Gate::policy(Classroom::class, ClassroomPolicy::class);
        Gate::policy(Teacher::class, TeacherPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(StudentRiskAssessment::class, RiskScoringPolicy::class);
        Gate::policy(Alumnus::class, AlumnusPolicy::class);
        Gate::policy(LegalizationRequest::class, LegalizationRequestPolicy::class);
        Gate::policy(TracerStudyPeriod::class, TracerStudyPeriodPolicy::class);
        Gate::policy(Grade::class, GradePolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(ReportCard::class, ReportCardPolicy::class);
    }

    private function registerMdmRouteBindings(): void
    {
        $bind = function (string $param, callable $liveResolver, string $modelClass): void {
            Route::bind($param, function (mixed $value) use ($liveResolver, $modelClass) {
                $repo = app(MdmRepository::class);
                if ($repo->isLiveMode()) {
                    $resolved = $liveResolver($repo, (int) $value);
                    if ($resolved !== null) {
                        return $resolved;
                    }
                    abort(404);
                }

                return $modelClass::query()->findOrFail($value);
            });
        };

        $bind('educationUnit', fn (MdmRepository $r, int $id) => $r->findUnit($id), EducationUnit::class);
        $bind('academicYear', fn (MdmRepository $r, int $id) => $r->findAcademicYear($id), AcademicYear::class);
        $bind('semester', fn (MdmRepository $r, int $id) => $r->findSemester($id), Semester::class);
        $bind('classroom', fn (MdmRepository $r, int $id) => $r->findClassroom($id), Classroom::class);
        $bind('teacher', fn (MdmRepository $r, int $id) => $r->findTeacher($id), Teacher::class);
        $bind('subject', fn (MdmRepository $r, int $id) => $r->findSubject($id), Subject::class);
        $bind('student', fn (MdmRepository $r, int $id) => $r->findStudent($id), Student::class);
        $bind('schedule', fn (MdmRepository $r, int $id) => $r->findSchedule($id), ClassSchedule::class);
        $bind('extracurricular', fn (MdmRepository $r, int $id) => $r->findExtracurricular($id), Extracurricular::class);
        $bind('teacherAssignment', fn (MdmRepository $r, int $id) => $r->teacherAssignments()->firstWhere('id', $id), TeacherAssignment::class);
    }
}
