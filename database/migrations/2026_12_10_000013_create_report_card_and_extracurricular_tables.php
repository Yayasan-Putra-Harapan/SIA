<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracurriculars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_unit_id')
                ->nullable()
                ->constrained('education_units')
                ->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('coach_name', 120)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['education_unit_id', 'is_active'], 'extracurriculars_unit_active_idx');
        });

        Schema::create('student_extracurriculars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('extracurricular_id')->constrained('extracurriculars')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->string('participation_note', 120)->nullable();
            $table->string('predicate', 60)->nullable();
            $table->text('description')->nullable();
            $table->string('coach_name_override', 120)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['student_id', 'extracurricular_id', 'academic_year_id', 'semester_id'],
                'student_extra_period_unique'
            );
            $table->index(['student_id', 'academic_year_id', 'semester_id'], 'student_extra_period_idx');
        });

        Schema::create('report_card_templates', function (Blueprint $table) {
            $table->id();
            $table->string('template_key', 64);
            $table->foreignId('education_unit_id')
                ->nullable()
                ->constrained('education_units')
                ->cascadeOnDelete();
            $table->string('school_level', 30)->nullable();
            $table->string('name', 150);
            $table->unsignedInteger('version_number')->default(1);
            $table->boolean('is_active')->default(true);

            // Kop & Identitas Sekolah
            $table->string('foundation_name', 180)->default('YAYASAN PENDIDIKAN PUTRA HARAPAN PURWOKERTO');
            $table->string('school_name', 180)->nullable();
            $table->text('school_address')->nullable();
            $table->string('school_phone', 60)->nullable();
            $table->string('logo_path', 255)->default('/images/logo.png');
            $table->string('report_title', 180)->default('LAPORAN HASIL BELAJAR PESERTA DIDIK');
            $table->string('subtitle', 180)->nullable();
            $table->string('issue_place', 100)->default('Purwokerto');
            $table->date('issue_date')->nullable();
            $table->string('principal_name', 150)->nullable();
            $table->string('principal_nip', 60)->nullable();

            // Komponen Rapor
            $table->boolean('show_nisn')->default(true);
            $table->boolean('show_birth_info')->default(true);
            $table->boolean('show_gender')->default(true);
            $table->boolean('show_phase')->default(true);
            $table->boolean('show_student_address')->default(true);
            $table->boolean('show_predicate')->default(true);
            $table->boolean('show_grade_description')->default(true);
            $table->boolean('show_subject_groups')->default(false);
            $table->boolean('show_extracurricular')->default(true);
            $table->boolean('show_attendance')->default(true);
            $table->boolean('show_homeroom_notes')->default(true);
            $table->boolean('show_promotion_decision')->default(true);
            $table->boolean('show_parent_signature')->default(true);

            $table->json('predicate_rules')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['education_unit_id', 'school_level', 'is_active'], 'rct_scope_active_idx');
            $table->index(['template_key', 'version_number'], 'rct_key_version_idx');
        });

        Schema::create('report_card_template_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_card_template_id')
                ->constrained('report_card_templates')
                ->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('subject_group', 120)->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_included')->default(true);
            $table->text('custom_description_template')->nullable();
            $table->timestamps();

            $table->unique(['report_card_template_id', 'subject_id'], 'rcts_template_subject_unique');
        });

        Schema::create('report_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('report_card_template_id')
                ->nullable()
                ->constrained('report_card_templates')
                ->nullOnDelete();
            $table->unsignedInteger('template_version')->default(1);

            $table->string('phase_label', 80)->nullable();
            $table->string('homeroom_teacher_name', 150)->nullable();
            $table->text('homeroom_notes')->nullable();
            $table->text('homeroom_recommendation')->nullable();
            $table->text('other_notes')->nullable();

            $table->string('promotion_status', 40)->default('belum_ditetapkan');
            $table->string('promotion_note', 255)->nullable();

            $table->string('status', 30)->default('belum_lengkap');
            $table->json('completeness_details')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->json('published_snapshot')->nullable();
            $table->boolean('is_test_data')->default(false);

            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id', 'semester_id'], 'report_cards_student_period_unique');
            $table->index(['education_unit_id', 'academic_year_id', 'semester_id', 'status'], 'rc_unit_period_status_idx');
            $table->index(['classroom_id', 'academic_year_id', 'semester_id'], 'rc_classroom_period_idx');
        });

        Schema::create('report_card_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_card_id')->constrained('report_cards')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->unsignedInteger('version_number')->default(1);
            $table->text('reason')->nullable();
            $table->json('snapshot_payload')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['report_card_id', 'created_at'], 'rch_report_card_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_histories');
        Schema::dropIfExists('report_cards');
        Schema::dropIfExists('report_card_template_subjects');
        Schema::dropIfExists('report_card_templates');
        Schema::dropIfExists('student_extracurriculars');
        Schema::dropIfExists('extracurriculars');
    }
};
