<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'opis_radova')) {
                $table->text('opis_radova')->nullable()->change();
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'napomene')) {
                $table->text('napomene')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'opis_radova')) {
                $table->string('opis_radova', 255)->nullable()->change();
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'napomene')) {
                $table->string('napomene', 255)->nullable()->change();
            }
        });
    }
};
