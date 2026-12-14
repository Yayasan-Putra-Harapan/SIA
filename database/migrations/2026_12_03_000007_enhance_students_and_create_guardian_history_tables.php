<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('entry_academic_year_id')
                ->nullable()
                ->after('classroom_id')
                ->constrained('academic_years')
                ->nullOnDelete();
            $table->string('full_name', 150)->nullable()->after('entry_academic_year_id');
            $table->string('gender', 20)->nullable()->after('nisn');
            $table->string('birth_place', 100)->nullable()->after('gender');
            $table->date('birth_date')->nullable()->after('birth_place');
            $table->string('religion', 40)->nullable()->after('birth_date');
            $table->string('address', 255)->nullable()->after('religion');
            $table->string('phone', 30)->nullable()->after('address');
            $table->string('email', 150)->nullable()->unique()->after('phone');
            $table->string('photo_path', 255)->nullable()->after('email');
            $table->string('status', 30)->default('aktif')->after('photo_path');
            $table->date('enrolled_at')->nullable()->after('status');
            $table->date('left_at')->nullable()->after('enrolled_at');
            $table->softDeletes();

            $table->index(['education_unit_id', 'status'], 'students_unit_status_idx');
            $table->index(['classroom_id', 'status'], 'students_classroom_status_idx');
            $table->index('full_name', 'students_full_name_idx');
        });

        // Sinkronkan data siswa eksisting dari tabel users tanpa menghapus data
        $existingStudents = DB::table('students')
            ->join('users', 'students.user_id', '=', 'users.id')
            ->select('students.id', 'users.name', 'users.email')
            ->get();

        foreach ($existingStudents as $student) {
            DB::table('students')
                ->where('id', $student->id)
                ->update([
                    'full_name' => $student->name,
                    'email' => $student->email,
                ]);
        }

        Schema::create('student_guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->string('father_name', 150)->nullable();
            $table->string('mother_name', 150)->nullable();
            $table->string('guardian_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('student_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->date('effective_date')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_id', 'created_at'], 'student_status_histories_student_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_status_histories');
        Schema::dropIfExists('student_guardians');

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_unit_status_idx');
            $table->dropIndex('students_classroom_status_idx');
            $table->dropIndex('students_full_name_idx');
            $table->dropSoftDeletes();
            $table->dropUnique(['email']);
            $table->dropConstrainedForeignId('entry_academic_year_id');
            $table->dropColumn([
                'full_name',
                'gender',
                'birth_place',
                'birth_date',
                'religion',
                'address',
                'phone',
                'email',
                'photo_path',
                'status',
                'enrolled_at',
                'left_at',
            ]);
        });
    }
};
