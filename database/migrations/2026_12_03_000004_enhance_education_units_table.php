<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('education_units', function (Blueprint $table) {
            $table->string('address', 255)->nullable()->after('has_risk_analysis');
            $table->string('phone', 30)->nullable()->after('address');
            $table->softDeletes();

            $table->index(['level', 'is_active'], 'education_units_level_active_idx');
        });
    }

    public function down(): void
    {
        Schema::table('education_units', function (Blueprint $table) {
            $table->dropIndex('education_units_level_active_idx');
            $table->dropSoftDeletes();
            $table->dropColumn(['address', 'phone']);
        });
    }
};
