<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrena_lista_ponuda_id')
                ->nullable()
                ->after('odobrena_document_id');
        });

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrena_lista_ponuda_id')
                ->nullable()
                ->after('sifra_ugovaranja');
        });
    }

    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->dropColumn('odobrena_lista_ponuda_id');
        });

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropColumn('odobrena_lista_ponuda_id');
        });
    }
};

