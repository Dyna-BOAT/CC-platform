<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_pocetak_ir')) {
                $table->date('pomereno_pocetak_ir')->nullable()->after('kraj_ir');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_kraj_ir')) {
                $table->date('pomereno_kraj_ir')->nullable()->after('pomereno_pocetak_ir');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_realni_pocetak')) {
                $table->date('pomereno_realni_pocetak')->nullable()->after('realni_kraj');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_realni_kraj')) {
                $table->date('pomereno_realni_kraj')->nullable()->after('pomereno_realni_pocetak');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            foreach ([
                'pomereno_pocetak_ir',
                'pomereno_kraj_ir',
                'pomereno_realni_pocetak',
                'pomereno_realni_kraj',
            ] as $col) {
                if (Schema::hasColumn('dinamika_izvodjenjas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
