<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrena_ponuda_id')->nullable()->after('pozicija_radova_id');
            $table->foreign('odobrena_ponuda_id')->references('id')->on('ponuda_dokuments');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->dropForeign(['odobrena_ponuda_id']);
            $table->dropColumn('odobrena_ponuda_id');
        });
    }
};