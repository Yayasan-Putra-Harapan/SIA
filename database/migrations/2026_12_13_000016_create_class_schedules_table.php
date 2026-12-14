<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('education_unit_id')->constrained('education_units')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1=Senin .. 6=Sabtu
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 80)->nullable();
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['classroom_id', 'day_of_week', 'start_time'], 'idx_sched_class_day_time');
            $table->index(['teacher_id', 'day_of_week', 'start_time'], 'idx_sched_teacher_day_time');
            $table->index(['education_unit_id', 'academic_year_id', 'day_of_week'], 'idx_sched_unit_year_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedules');
    }
};
