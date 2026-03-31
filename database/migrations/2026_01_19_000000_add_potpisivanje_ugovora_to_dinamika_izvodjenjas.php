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
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->date('potpisivanje_ugovora')->nullable()->after('kraj_ir');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropColumn('potpisivanje_ugovora');
        });
    }
};
