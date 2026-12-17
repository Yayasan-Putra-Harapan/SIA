<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'sso_sub')) {
                $table->string('sso_sub')->nullable()->unique()->after('master_data_id');
            }
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'sso_sub')) {
                $table->dropUnique(['sso_sub']);
                $table->dropColumn('sso_sub');
            }
        });
    }
};
