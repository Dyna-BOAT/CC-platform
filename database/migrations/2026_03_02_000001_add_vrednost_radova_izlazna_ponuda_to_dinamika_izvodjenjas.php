<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                if (!Schema::hasColumn('dinamika_izvodjenjas', 'vrednost_radova_izlazna_ponuda')) {
                    $table->decimal('vrednost_radova_izlazna_ponuda', 15, 2)->nullable()->after('planirana_vrednost_radova');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                if (Schema::hasColumn('dinamika_izvodjenjas', 'vrednost_radova_izlazna_ponuda')) {
                    $table->dropColumn('vrednost_radova_izlazna_ponuda');
                }
            });
        }
    }
};
