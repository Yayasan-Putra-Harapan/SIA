<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'education_units',
            'users',
            'academic_years',
            'semesters',
            'teachers',
            'classrooms',
            'subjects',
            'students',
            'teacher_assignments',
            'extracurriculars',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'master_data_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $table->unsignedBigInteger('master_data_id')->nullable()->after('id');
                    $table->index('master_data_id', "{$tableName}_master_data_id_idx");
                });
            }
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'last_synced_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('last_synced_at')->nullable()->after('remember_token');
            });
        }

        if (Schema::hasTable('subjects') && ! Schema::hasColumn('subjects', 'subject_group')) {
            Schema::table('subjects', function (Blueprint $table): void {
                $table->string('subject_group', 60)->nullable()->after('name');
            });
        }

        if (Schema::hasTable('extracurriculars')) {
            Schema::table('extracurriculars', function (Blueprint $table): void {
                if (! Schema::hasColumn('extracurriculars', 'code')) {
                    $table->string('code', 40)->nullable()->after('education_unit_id');
                }
                if (! Schema::hasColumn('extracurriculars', 'category')) {
                    $table->string('category', 50)->nullable()->after('name');
                }
                if (! Schema::hasColumn('extracurriculars', 'quota')) {
                    $table->unsignedInteger('quota')->nullable()->after('coach_name');
                }
            });
        }

        if (! Schema::hasTable('master_data_sync_logs')) {
            Schema::create('master_data_sync_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('action', 120);
                $table->string('endpoint', 120);
                $table->boolean('ok')->default(false);
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_type', 60)->nullable();
                $table->text('message');
                $table->unsignedInteger('item_count')->default(0);
                $table->unsignedInteger('synced_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->json('details')->nullable();
                $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('checked_at')->useCurrent();
                $table->timestamps();

                $table->index(['endpoint', 'checked_at'], 'mdm_sync_logs_endpoint_checked_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('master_data_sync_logs');

        if (Schema::hasTable('extracurriculars')) {
            Schema::table('extracurriculars', function (Blueprint $table): void {
                foreach (['code', 'category', 'quota'] as $col) {
                    if (Schema::hasColumn('extracurriculars', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('subjects') && Schema::hasColumn('subjects', 'subject_group')) {
            Schema::table('subjects', function (Blueprint $table): void {
                $table->dropColumn('subject_group');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'last_synced_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('last_synced_at');
            });
        }

        $tables = [
            'education_units',
            'users',
            'academic_years',
            'semesters',
            'teachers',
            'classrooms',
            'subjects',
            'students',
            'teacher_assignments',
            'extracurriculars',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'master_data_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $table->dropIndex("{$tableName}_master_data_id_idx");
                    $table->dropColumn('master_data_id');
                });
            }
        }
    }
};
