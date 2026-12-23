<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        // A project created from a tender has no mailbox login.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            if (Schema::hasColumn('projects', 'email')) {
                Schema::table('projects', function (Blueprint $table) {
                    $table->string('email')->nullable()->change();
                });
            }
            if (Schema::hasColumn('projects', 'password')) {
                Schema::table('projects', function (Blueprint $table) {
                    $table->string('password')->nullable()->change();
                });
            }

            return;
        }

        if (Schema::hasColumn('projects', 'email')) {
            DB::statement('ALTER TABLE projects MODIFY email VARCHAR(255) NULL');
        }
        if (Schema::hasColumn('projects', 'password')) {
            DB::statement('ALTER TABLE projects MODIFY password VARCHAR(255) NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        if (Schema::hasColumn('projects', 'email')) {
            DB::statement("UPDATE projects SET email = CONCAT('project-', id, '@local') WHERE email IS NULL");
            DB::statement('ALTER TABLE projects MODIFY email VARCHAR(255) NOT NULL');
        }
        if (Schema::hasColumn('projects', 'password')) {
            DB::statement("UPDATE projects SET password = '' WHERE password IS NULL");
            DB::statement('ALTER TABLE projects MODIFY password VARCHAR(255) NOT NULL');
        }
    }
};
