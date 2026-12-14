<?php

namespace App\Providers;

use App\Models\AcademicYear;
use App\Models\AhpEvaluator;
use App\Models\Alumnus;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\LegalizationRequest;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\StudentRiskAssessment;
use App\Models\Subject;
use App\Models\Teacher;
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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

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
}
