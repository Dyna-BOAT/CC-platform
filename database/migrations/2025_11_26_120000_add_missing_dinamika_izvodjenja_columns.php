<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The first dinamika table is a short stub. The later create is skipped when that
        // table already exists, so columns expected by later migrations never appear.
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'tender_id')) {
                $table->unsignedBigInteger('tender_id')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'plan_ugovaranja_id')) {
                $table->unsignedBigInteger('plan_ugovaranja_id')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'grupa_radova_id')) {
                $table->unsignedBigInteger('grupa_radova_id')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'vrsta_radova_id')) {
                $table->unsignedBigInteger('vrsta_radova_id')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'pozicija_radova_id')) {
                $table->unsignedBigInteger('pozicija_radova_id')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'opis_radova')) {
                $table->string('opis_radova')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'pocetak_ir')) {
                $table->date('pocetak_ir')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'kraj_ir')) {
                $table->date('kraj_ir')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'planirana_vrednost_radova')) {
                $table->decimal('planirana_vrednost_radova', 15, 2)->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'verzija_br')) {
                $table->unsignedInteger('verzija_br')->default(1);
            }
        });
    }

    public function down(): void
    {
        // Leave columns in place. Later migrations depend on them.
    }
};
