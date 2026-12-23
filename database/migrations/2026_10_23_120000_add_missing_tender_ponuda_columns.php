<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('tender_ponudas', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'prihvacena')) {
                $table->string('prihvacena', 10)->default('ne');
            }
            if (! Schema::hasColumn('tender_ponudas', 'valuta')) {
                $table->string('valuta', 10)->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'verzija_br')) {
                $table->unsignedInteger('verzija_br')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'datum_sastanka')) {
                $table->date('datum_sastanka')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'zapisnik_sastanka_google_id')) {
                $table->string('zapisnik_sastanka_google_id')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'rok_izvodjenja')) {
                $table->string('rok_izvodjenja')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'napomene')) {
                $table->text('napomene')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            foreach ([
                'user_id',
                'prihvacena',
                'valuta',
                'verzija_br',
                'datum_sastanka',
                'zapisnik_sastanka_google_id',
                'rok_izvodjenja',
                'napomene',
            ] as $column) {
                if (Schema::hasColumn('tender_ponudas', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
