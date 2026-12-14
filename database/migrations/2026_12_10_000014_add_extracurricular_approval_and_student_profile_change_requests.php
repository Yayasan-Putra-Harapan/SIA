<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_extracurriculars', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('coach_name_override');
            $table->text('rejection_reason')->nullable()->after('status');
            $table->foreignId('reviewed_by')->nullable()->after('recorded_by')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');

            $table->index(['education_unit_id', 'status'], 'student_extra_unit_status_idx');
        });

        // Catatan lama yang sudah tersimpan langsung oleh guru/admin sebelum fitur pendaftaran siswa berstatus disetujui
        DB::table('student_extracurriculars')->update([
            'status' => 'approved',
            'reviewed_at' => now(),
        ]);

        Schema::create('student_profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('education_unit_id')->constrained('education_units')->restrictOnDelete();
            $table->string('field_name', 60);
            $table->string('requested_value', 255);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status'], 'spcr_student_status_idx');
            $table->index(['education_unit_id', 'status'], 'spcr_unit_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_profile_change_requests');

        Schema::table('student_extracurriculars', function (Blueprint $table) {
            $table->dropIndex('student_extra_unit_status_idx');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'rejection_reason', 'reviewed_at']);
        });
    }
};
