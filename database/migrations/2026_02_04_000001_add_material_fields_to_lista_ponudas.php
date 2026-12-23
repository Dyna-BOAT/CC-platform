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
            $table->boolean('materijal')->default(false);
            $table->boolean('radimaterijal')->default(false);
            $table->boolean('rad')->default(false);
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
