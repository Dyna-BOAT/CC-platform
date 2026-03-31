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
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->boolean('materijal')->default(false)->after('vrednost_radova');
            $table->boolean('radimaterijal')->default(false)->after('materijal');
            $table->boolean('rad')->default(false)->after('radimaterijal');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->dropColumn(['materijal', 'radimaterijal', 'rad']);
        });
    }
};
