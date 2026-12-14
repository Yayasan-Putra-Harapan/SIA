<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alumni', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('student_id')
                ->nullable()
                ->unique()
                ->after('user_id')
                ->constrained('students')
                ->nullOnDelete();
            $table->string('nis', 30)->nullable()->after('education_unit_id');
            $table->string('nisn', 30)->nullable()->after('nis');
            $table->string('full_name', 150)->nullable()->after('nisn');
            $table->string('gender', 20)->nullable()->after('full_name');
            $table->string('birth_place', 100)->nullable()->after('gender');
            $table->date('birth_date')->nullable()->after('birth_place');
            $table->string('email', 150)->nullable()->unique()->after('phone');
            $table->string('entry_year', 10)->nullable()->after('email');
            $table->string('last_class_name', 80)->nullable()->after('graduation_year');
            $table->text('education_history')->nullable()->after('last_class_name');
            $table->string('job_title', 150)->nullable()->after('current_activity');
            $table->string('institution_name', 150)->nullable()->after('job_title');
            $table->string('alumni_status', 40)->default('aktif')->after('institution_name');
            $table->softDeletes();

            $table->index(['education_unit_id', 'graduation_year'], 'alumni_unit_grad_idx');
            $table->index('full_name', 'alumni_full_name_idx');
            $table->index('nis', 'alumni_nis_idx');
            $table->index('nisn', 'alumni_nisn_idx');
        });

        // Sinkronkan data alumni eksisting dari users tanpa menghapus atau menimpa data yang sudah ada
        $existingAlumni = DB::table('alumni')
            ->join('users', 'alumni.user_id', '=', 'users.id')
            ->select('alumni.id', 'users.name', 'users.email')
            ->get();

        foreach ($existingAlumni as $alumnus) {
            DB::table('alumni')
                ->where('id', $alumnus->id)
                ->update([
                    'full_name' => $alumnus->name,
                    'email' => $alumnus->email,
                ]);
        }

        Schema::create('alumni_profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alumnus_id')->constrained('alumni')->cascadeOnDelete();
            $table->string('field_name', 60);
            $table->string('requested_value', 255);
            $table->text('reason');
            $table->string('status', 30)->default('diajukan');
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['alumnus_id', 'status'], 'alm_change_req_alm_idx');
        });

        Schema::create('legalization_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('requires_supporting_file')->default(true);
            $table->string('supporting_file_note', 255)->nullable();
            $table->unsignedSmallInteger('max_copies')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('legalization_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 40)->unique();
            $table->foreignId('alumnus_id')->constrained('alumni')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('document_type_id')->constrained('legalization_document_types')->restrictOnDelete();
            $table->string('purpose', 255);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('supporting_file_path', 255)->nullable();
            $table->string('supporting_file_name', 255)->nullable();
            $table->string('result_file_path', 255)->nullable();
            $table->string('result_file_name', 255)->nullable();
            $table->string('status', 30)->default('diajukan');
            $table->text('admin_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('last_status_changed_at')->useCurrent();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['alumnus_id', 'status'], 'leg_req_alm_status_idx');
            $table->index(['education_unit_id', 'status'], 'leg_req_unit_status_idx');
        });

        Schema::create('legalization_request_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legalization_request_id')->constrained('legalization_requests')->cascadeOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['legalization_request_id', 'created_at'], 'leg_hist_req_idx');
        });

        Schema::create('tracer_study_periods', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->foreignId('education_unit_id')->nullable()->constrained('education_units')->nullOnDelete();
            $table->json('target_graduation_years')->nullable();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_active', 'education_unit_id'], 'ts_period_active_idx');
        });

        Schema::create('tracer_study_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracer_study_period_id')->constrained('tracer_study_periods')->cascadeOnDelete();
            $table->string('question_text', 255);
            $table->string('question_type', 30);
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('sort_order')->default(1);
            $table->string('category_key', 50)->nullable();
            $table->timestamps();

            $table->index(['tracer_study_period_id', 'sort_order'], 'ts_q_period_idx');
        });

        Schema::create('tracer_study_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracer_study_question_id')->constrained('tracer_study_questions')->cascadeOnDelete();
            $table->string('label', 150);
            $table->string('value', 100);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('tracer_study_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracer_study_period_id')->constrained('tracer_study_periods')->cascadeOnDelete();
            $table->foreignId('alumnus_id')->constrained('alumni')->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            $table->boolean('allow_revision')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('revision_granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tracer_study_period_id', 'alumnus_id'], 'ts_resp_period_alm_unique');
        });

        Schema::create('tracer_study_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracer_study_response_id')->constrained('tracer_study_responses')->cascadeOnDelete();
            $table->foreignId('tracer_study_question_id')->constrained('tracer_study_questions')->cascadeOnDelete();
            $table->text('answer_text')->nullable();
            $table->json('answer_json')->nullable();
            $table->integer('answer_number')->nullable();
            $table->date('answer_date')->nullable();
            $table->timestamps();

            $table->unique(['tracer_study_response_id', 'tracer_study_question_id'], 'ts_ans_resp_q_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracer_study_answers');
        Schema::dropIfExists('tracer_study_responses');
        Schema::dropIfExists('tracer_study_options');
        Schema::dropIfExists('tracer_study_questions');
        Schema::dropIfExists('tracer_study_periods');
        Schema::dropIfExists('legalization_request_histories');
        Schema::dropIfExists('legalization_requests');
        Schema::dropIfExists('legalization_document_types');
        Schema::dropIfExists('alumni_profile_change_requests');

        Schema::table('alumni', function (Blueprint $table) {
            $table->dropIndex('alumni_unit_grad_idx');
            $table->dropIndex('alumni_full_name_idx');
            $table->dropIndex('alumni_nis_idx');
            $table->dropIndex('alumni_nisn_idx');
            $table->dropSoftDeletes();
            $table->dropUnique(['email']);
            $table->dropConstrainedForeignId('student_id');
            $table->dropColumn([
                'nis',
                'nisn',
                'full_name',
                'gender',
                'birth_place',
                'birth_date',
                'email',
                'entry_year',
                'last_class_name',
                'education_history',
                'job_title',
                'institution_name',
                'alumni_status',
            ]);
        });
    }
};
