<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_normalization_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version_number')->default(1);
            $table->decimal('c1_min', 10, 4)->default(0.0000);
            $table->decimal('c1_max', 10, 4)->default(100.0000);
            $table->decimal('c2_min', 10, 4)->default(0.0000);
            $table->decimal('c2_max', 10, 4)->default(20.0000);
            $table->boolean('c2_is_research_approved')->default(false);
            $table->decimal('c3_min', 10, 4)->default(0.0000);
            $table->decimal('c3_max', 10, 4)->default(100.0000);
            $table->boolean('c3_is_research_approved')->default(false);
            $table->decimal('c4_min', 10, 4)->default(0.0000);
            $table->decimal('c4_max', 10, 4)->default(100.0000);
            $table->text('documentation_notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('risk_analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->string('scope_type', 30); // student | classroom | unit
            $table->foreignId('education_unit_id')->nullable()->constrained('education_units')->nullOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('previous_semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->foreignId('ahp_final_configuration_id')->constrained('ahp_final_configurations')->restrictOnDelete();
            $table->foreignId('risk_normalization_config_id')->constrained('risk_normalization_configs')->restrictOnDelete();
            $table->json('ahp_weights_snapshot');
            $table->json('normalization_snapshot');
            $table->unsignedInteger('total_targeted')->default(0);
            $table->unsignedInteger('completed_count')->default(0);
            $table->unsignedInteger('incomplete_count')->default(0);
            $table->boolean('is_test_data')->default(false);
            $table->foreignId('analyzed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('analyzed_at')->useCurrent();
            $table->timestamps();

            $table->index(['academic_year_id', 'semester_id'], 'risk_runs_period_idx');
        });

        Schema::create('student_risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_analysis_run_id')->constrained('risk_analysis_runs')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('previous_semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->boolean('is_current')->default(true);
            $table->string('analysis_status', 30); // data_incomplete | completed
            $table->json('missing_criteria')->nullable();
            $table->json('missing_notes')->nullable();
            $table->decimal('c1_value', 10, 4)->nullable();
            $table->decimal('c2_value', 10, 4)->nullable();
            $table->decimal('c3_value', 10, 4)->nullable();
            $table->decimal('c4_value', 10, 4)->nullable();
            $table->decimal('n1_value', 12, 8)->nullable();
            $table->decimal('n2_value', 12, 8)->nullable();
            $table->decimal('n3_value', 12, 8)->nullable();
            $table->decimal('n4_value', 12, 8)->nullable();
            $table->decimal('w1_value', 12, 8);
            $table->decimal('w2_value', 12, 8);
            $table->decimal('w3_value', 12, 8);
            $table->decimal('w4_value', 12, 8);
            $table->decimal('contrib_c1', 12, 8)->nullable();
            $table->decimal('contrib_c2', 12, 8)->nullable();
            $table->decimal('contrib_c3', 12, 8)->nullable();
            $table->decimal('contrib_c4', 12, 8)->nullable();
            $table->decimal('risk_score', 12, 8)->nullable();
            $table->string('risk_category', 20)->nullable(); // rendah | sedang | tinggi
            $table->text('explanation')->nullable();
            $table->boolean('is_test_data')->default(false);
            $table->foreignId('analyzed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('analyzed_at')->useCurrent();
            $table->timestamps();

            $table->index(['student_id', 'academic_year_id', 'semester_id', 'is_current'], 'sra_student_period_curr_idx');
            $table->index(['education_unit_id', 'academic_year_id', 'semester_id', 'is_current'], 'sra_unit_period_curr_idx');
            $table->index(['classroom_id', 'is_current', 'risk_category'], 'sra_class_cat_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_risk_assessments');
        Schema::dropIfExists('risk_analysis_runs');
        Schema::dropIfExists('risk_normalization_configs');
    }
};
