<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->foreignId('academic_year_id')
                ->nullable()
                ->after('grade_level')
                ->constrained('academic_years')
                ->restrictOnDelete();
            $table->foreignId('homeroom_teacher_id')
                ->nullable()
                ->after('academic_year')
                ->constrained('teachers')
                ->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('homeroom_teacher_id');
            $table->softDeletes();

            $table->index(['education_unit_id', 'academic_year_id', 'is_active'], 'classrooms_unit_year_active_idx');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('full_name', 150)->nullable()->after('education_unit_id');
            $table->string('nuptk', 40)->nullable()->unique()->after('nip');
            $table->string('gender', 20)->nullable()->after('nuptk');
            $table->string('birth_place', 100)->nullable()->after('gender');
            $table->date('birth_date')->nullable()->after('birth_place');
            $table->string('address', 255)->nullable()->after('birth_date');
            $table->string('phone', 30)->nullable()->after('address');
            $table->string('email', 150)->nullable()->unique()->after('phone');
            $table->boolean('is_active')->default(true)->after('email');
            $table->softDeletes();

            $table->index(['education_unit_id', 'is_active'], 'teachers_unit_active_idx');
            $table->index('full_name', 'teachers_full_name_idx');
        });

        // Sinkronkan full_name dan email guru yang sudah ada dari tabel users tanpa menghapus data
        $existingTeachers = DB::table('teachers')
            ->join('users', 'teachers.user_id', '=', 'users.id')
            ->select('teachers.id', 'users.name', 'users.email')
            ->get();

        foreach ($existingTeachers as $teacher) {
            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'full_name' => $teacher->name,
                    'email' => $teacher->email,
                ]);
        }

        Schema::table('subjects', function (Blueprint $table) {
            $table->decimal('default_kkm', 5, 2)->default(75.00)->after('name');
            $table->boolean('is_active')->default(true)->after('default_kkm');
            $table->softDeletes();

            $table->index(['education_unit_id', 'is_active'], 'subjects_unit_active_idx');
        });

        Schema::create('subject_kkms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->decimal('kkm', 5, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['subject_id', 'academic_year_id'], 'subject_kkms_subject_year_unique');
            $table->index(['education_unit_id', 'academic_year_id'], 'subject_kkms_unit_year_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_kkms');

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropIndex('subjects_unit_active_idx');
            $table->dropSoftDeletes();
            $table->dropColumn(['default_kkm', 'is_active']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropIndex('teachers_unit_active_idx');
            $table->dropIndex('teachers_full_name_idx');
            $table->dropSoftDeletes();
            $table->dropUnique(['nuptk']);
            $table->dropUnique(['email']);
            $table->dropColumn([
                'full_name',
                'nuptk',
                'gender',
                'birth_place',
                'birth_date',
                'address',
                'phone',
                'email',
                'is_active',
            ]);
        });

        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropIndex('classrooms_unit_year_active_idx');
            $table->dropConstrainedForeignId('homeroom_teacher_id');
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropSoftDeletes();
            $table->dropColumn('is_active');
        });
    }
};
