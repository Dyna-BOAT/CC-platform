<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (! Schema::hasColumn('situacija_izlazna', 'datum_prometa')) {
                $table->date('datum_prometa')->nullable()->after('datum_izdavanja');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (Schema::hasColumn('situacija_izlazna', 'datum_prometa')) {
                $table->dropColumn('datum_prometa');
            }
        });
    }
};
