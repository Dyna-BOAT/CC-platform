<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tender_izvodjenje_dokumenta')) {
            return;
        }

        if (! Schema::hasColumn('tender_izvodjenje_dokumenta', 'za_izvodjenje')) {
            Schema::table('tender_izvodjenje_dokumenta', function (Blueprint $table) {
                $table->boolean('za_izvodjenje')->default(false)->after('file_id');
            });
        }
        if (! Schema::hasColumn('tender_izvodjenje_dokumenta', 'je_predmer')) {
            Schema::table('tender_izvodjenje_dokumenta', function (Blueprint $table) {
                $table->boolean('je_predmer')->default(false)->after('za_izvodjenje');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('tender_izvodjenje_dokumenta')) {
            return;
        }

        Schema::table('tender_izvodjenje_dokumenta', function (Blueprint $table) {
            if (Schema::hasColumn('tender_izvodjenje_dokumenta', 'je_predmer')) {
                $table->dropColumn('je_predmer');
            }
            if (Schema::hasColumn('tender_izvodjenje_dokumenta', 'za_izvodjenje')) {
                $table->dropColumn('za_izvodjenje');
            }
        });
    }
};
