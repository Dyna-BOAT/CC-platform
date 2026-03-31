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
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->string('jedinica_mere')->nullable()->after('planirana_vrednost_radova');
            $table->decimal('kolicina', 15, 3)->nullable()->after('jedinica_mere');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropColumn(['jedinica_mere', 'kolicina']);
        });
    }
};
