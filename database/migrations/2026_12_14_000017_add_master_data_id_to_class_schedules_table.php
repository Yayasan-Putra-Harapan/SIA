<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_schedules', function (Blueprint $table): void {
            $table->unsignedBigInteger('master_data_id')->nullable()->after('id')->unique('uq_class_schedules_mdm_id');
        });
    }

    public function down(): void
    {
        Schema::table('class_schedules', function (Blueprint $table): void {
            $table->dropUnique('uq_class_schedules_mdm_id');
            $table->dropColumn('master_data_id');
        });
    }
};
