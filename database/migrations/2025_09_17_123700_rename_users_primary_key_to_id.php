<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Older dump named the users primary key primary_key. Eloquent and foreign keys expect id.
        if (Schema::hasTable('users')
            && Schema::hasColumn('users', 'primary_key')
            && ! Schema::hasColumn('users', 'id')) {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                DB::statement('ALTER TABLE users RENAME COLUMN primary_key TO id');
            } else {
                DB::statement('ALTER TABLE `users` CHANGE `primary_key` `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
            }
        }

        // A failed fresh install can leave alarms without alarms_user_id_foreign. Drop only that empty shell.
        // information_schema is MySQL-only; SQLite installs do not need this repair.
        if (! Schema::hasTable('alarms') || Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        $fk = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
            ['alarms', 'alarms_user_id_foreign']
        );
        if ($fk === [] && DB::table('alarms')->count() === 0) {
            Schema::drop('alarms');
        }
    }

    public function down(): void
    {
        // Irreversible rename: id is the column the application uses.
    }
};
