<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_unit_id')
                ->nullable()
                ->unique()
                ->constrained('education_units')
                ->cascadeOnDelete();
            $table->decimal('min_score', 6, 2)->default(0.00);
            $table->decimal('max_score', 6, 2)->default(100.00);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('assessment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_unit_id')
                ->constrained('education_units')
                ->cascadeOnDelete();
            $table->foreignId('subject_id')
                ->nullable()
                ->constrained('subjects')
                ->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->decimal('weight', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['education_unit_id', 'subject_id', 'is_active'], 'assessment_components_scope_idx');
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->decimal('final_score', 6, 2);
            $table->decimal('kkm_snapshot', 5, 2);
            $table->boolean('is_passed')->default(false);
            $table->json('component_scores')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['student_id', 'subject_id', 'academic_year_id', 'semester_id'],
                'grades_student_subject_period_unique'
            );
            $table->index(['classroom_id', 'subject_id', 'semester_id'], 'grades_class_subj_sem_idx');
            $table->index(['education_unit_id', 'academic_year_id', 'semester_id'], 'grades_unit_period_idx');
            $table->index(['student_id', 'academic_year_id', 'semester_id'], 'grades_student_period_idx');
        });

        Schema::create('grade_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->decimal('previous_score', 6, 2)->nullable();
            $table->decimal('new_score', 6, 2);
            $table->decimal('previous_kkm', 5, 2)->nullable();
            $table->decimal('new_kkm', 5, 2);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['grade_id', 'created_at'], 'grade_histories_grade_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_histories');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('assessment_components');
        Schema::dropIfExists('grade_scales');
    }
};
