<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('situacija_izlazna')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                if (!Schema::hasColumn('situacija_izlazna', 'tip')) {
                    $table->string('tip', 50)->nullable()->after('id');
                    $table->index('tip');
                }
            });
        }

        if (Schema::hasTable('situacija_ulazna')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                if (!Schema::hasColumn('situacija_ulazna', 'tip')) {
                    $table->string('tip', 50)->nullable()->after('id');
                    $table->index('tip');
                }
                if (!Schema::hasColumn('situacija_ulazna', 'vrednost')) {
                    $table->decimal('vrednost', 15, 2)->nullable()->after('procenat_izvedenih_radova');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('situacija_izlazna') && Schema::hasColumn('situacija_izlazna', 'tip')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                $table->dropIndex(['tip']);
                $table->dropColumn('tip');
            });
        }

        if (Schema::hasTable('situacija_ulazna')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                if (Schema::hasColumn('situacija_ulazna', 'tip')) {
                    $table->dropIndex(['tip']);
                    $table->dropColumn('tip');
                }
                if (Schema::hasColumn('situacija_ulazna', 'vrednost')) {
                    $table->dropColumn('vrednost');
                }
            });
        }
    }
};

