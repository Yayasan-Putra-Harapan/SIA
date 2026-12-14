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
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 60)->unique()->after('name');
            $table->foreignId('role_id')
                ->nullable()
                ->after('password')
                ->constrained('roles')
                ->restrictOnDelete();
            $table->foreignId('education_unit_id')
                ->nullable()
                ->after('role_id')
                ->constrained('education_units')
                ->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('education_unit_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('education_unit_id');
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn(['username', 'is_active']);
        });
    }
};
