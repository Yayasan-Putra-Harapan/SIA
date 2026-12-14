<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->string('nip', 40)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_unit_id')->constrained('education_units')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->timestamps();

            $table->unique(['education_unit_id', 'code']);
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_unit_id')->constrained('education_units')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('grade_level', 30)->nullable();
            $table->string('academic_year', 20);
            $table->timestamps();

            $table->unique(['education_unit_id', 'name', 'academic_year']);
        });

        Schema::create('teacher_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->boolean('is_homeroom')->default(false);
            $table->timestamps();

            $table->unique(['teacher_id', 'classroom_id', 'subject_id']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->string('nis', 30)->nullable()->unique();
            $table->string('nisn', 30)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('alumni', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->nullable()->constrained('education_units')->nullOnDelete();
            $table->string('graduation_year', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('current_activity', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alumni');
        Schema::dropIfExists('students');
        Schema::dropIfExists('teacher_assignments');
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('teachers');
    }
};
