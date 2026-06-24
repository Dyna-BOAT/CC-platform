<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'investitor')) {
                $table->text('investitor')->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'projektant')) {
                $table->text('projektant')->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'izvodjac_radova')) {
                $table->text('izvodjac_radova')->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'name')) {
                $table->text('name')->change();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'investitor')) {
                $table->string('investitor', 255)->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'projektant')) {
                $table->string('projektant', 255)->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'izvodjac_radova')) {
                $table->string('izvodjac_radova', 255)->nullable()->change();
            }
            if (Schema::hasColumn('projects', 'name')) {
                $table->string('name', 255)->change();
            }
        });
    }
};
