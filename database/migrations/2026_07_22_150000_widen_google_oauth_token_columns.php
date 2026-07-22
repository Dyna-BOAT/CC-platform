<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Google OAuth access tokeni često > 255 karaktera (VARCHAR truncates → SQLSTATE 1406).
        foreach (['users', 'projects', 'tenders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'google_access_token')) {
                    $table->text('google_access_token')->nullable()->change();
                }
                if (Schema::hasColumn($tableName, 'google_refresh_token')) {
                    $table->text('google_refresh_token')->nullable()->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'projects', 'tenders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'google_access_token')) {
                    $table->string('google_access_token', 255)->nullable()->change();
                }
                if (Schema::hasColumn($tableName, 'google_refresh_token')) {
                    $table->string('google_refresh_token', 255)->nullable()->change();
                }
            });
        }
    }
};
