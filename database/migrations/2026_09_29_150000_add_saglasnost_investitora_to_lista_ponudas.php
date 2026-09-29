<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'prosledjeno_obradi_at')) {
                $table->timestamp('prosledjeno_obradi_at')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'prilagodjena_ponuda')) {
                $table->text('prilagodjena_ponuda')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'saglasnost_status')) {
                $table->string('saglasnost_status', 32)->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'investitor_komentar')) {
                $table->text('investitor_komentar')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'investitor_odgovorio_at')) {
                $table->timestamp('investitor_odgovorio_at')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'nabavka_zatrazena_at')) {
                $table->timestamp('nabavka_zatrazena_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            foreach ([
                'nabavka_zatrazena_at',
                'investitor_odgovorio_at',
                'investitor_komentar',
                'saglasnost_status',
                'prilagodjena_ponuda',
                'prosledjeno_obradi_at',
            ] as $column) {
                if (Schema::hasColumn('lista_ponudas', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
