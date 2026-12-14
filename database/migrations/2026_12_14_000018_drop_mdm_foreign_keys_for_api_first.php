<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $mdmTables = [
            'users',
            'students',
            'teachers',
            'classrooms',
            'subjects',
            'education_units',
            'academic_years',
            'semesters',
            'extracurriculars',
        ];

        $placeholders = implode(', ', array_fill(0, count($mdmTables), '?'));

        $fks = DB::select(
            "SELECT kcu.TABLE_NAME, kcu.CONSTRAINT_NAME
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             JOIN information_schema.KEY_COLUMN_USAGE kcu
               ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
              AND rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
             WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
               AND kcu.REFERENCED_TABLE_NAME IN ({$placeholders})
             GROUP BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME",
            $mdmTables
        );

        foreach ($fks as $fk) {
            if (! Schema::hasTable($fk->TABLE_NAME)) {
                continue;
            }
            DB::statement(sprintf(
                'ALTER TABLE `%s` DROP FOREIGN KEY `%s`',
                $fk->TABLE_NAME,
                $fk->CONSTRAINT_NAME
            ));
        }
    }

    public function down(): void
    {
        // Foreign keys pointing to MDM-owned tables are intentionally omitted in API-First mode.
    }
};
