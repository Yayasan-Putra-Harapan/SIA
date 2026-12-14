<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ahp_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 120);
            $table->text('description');
            $table->string('risk_direction', 40);
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();
        });

        Schema::create('ahp_evaluators', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('title', 120);
            $table->string('school_level', 20);
            $table->foreignId('education_unit_id')->nullable()->constrained('education_units')->nullOnDelete();
            $table->string('evaluator_name', 150)->nullable();
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['school_level', 'is_active'], 'ahp_eval_level_active_idx');
        });

        Schema::create('ahp_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ahp_evaluator_id')->constrained('ahp_evaluators')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->date('assessment_date');
            $table->string('evaluator_name_snapshot', 150)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_test_data')->default(false);
            $table->boolean('is_current')->default(true);
            $table->decimal('lambda_max', 14, 8);
            $table->decimal('consistency_index', 14, 8);
            $table->decimal('random_index', 8, 4)->default(0.9000);
            $table->decimal('consistency_ratio', 14, 8);
            $table->boolean('is_consistent');
            $table->json('matrix_snapshot');
            $table->json('column_sums_snapshot');
            $table->json('normalized_snapshot');
            $table->json('weights_snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ahp_evaluator_id', 'version_number'], 'ahp_assess_eval_ver_unique');
            $table->index(['ahp_evaluator_id', 'is_current'], 'ahp_assess_eval_curr_idx');
        });

        Schema::create('ahp_pairwise_comparisons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ahp_assessment_id')->constrained('ahp_assessments')->cascadeOnDelete();
            $table->string('row_criterion_code', 10);
            $table->string('col_criterion_code', 10);
            $table->string('preferred_side', 10); // left | right | equal
            $table->unsignedTinyInteger('saaty_scale'); // 1..9
            $table->decimal('numeric_value', 16, 10);
            $table->decimal('reciprocal_value', 16, 10);
            $table->timestamps();

            $table->unique(['ahp_assessment_id', 'row_criterion_code', 'col_criterion_code'], 'ahp_pair_unique');
        });

        Schema::create('ahp_priority_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ahp_assessment_id')->constrained('ahp_assessments')->cascadeOnDelete();
            $table->string('criterion_code', 10);
            $table->decimal('weight', 14, 10);
            $table->decimal('percentage', 8, 4);
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();

            $table->unique(['ahp_assessment_id', 'criterion_code'], 'ahp_weight_crit_unique');
        });

        Schema::create('ahp_final_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('status', 40)->default('pending_methodology');
            $table->string('combination_method', 80)->nullable();
            $table->json('source_assessment_ids')->nullable();
            $table->json('adopted_weights')->nullable();
            $table->text('methodology_notes')->nullable();
            $table->foreignId('configured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('configured_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ahp_final_configurations');
        Schema::dropIfExists('ahp_priority_weights');
        Schema::dropIfExists('ahp_pairwise_comparisons');
        Schema::dropIfExists('ahp_assessments');
        Schema::dropIfExists('ahp_evaluators');
        Schema::dropIfExists('ahp_criteria');
    }
};
