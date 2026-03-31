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
        Schema::table('situacija_ulazna', function (Blueprint $table) {
            $table->date('datum_izdavanja')->nullable();
            $table->date('datum_naplate')->nullable();
            $table->string('valuta')->default('RSD');
            $table->decimal('procenat_izvedenih_radova', 5, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('situacija_ulazna', function (Blueprint $table) {
            $table->dropColumn(['datum_izdavanja', 'datum_naplate', 'valuta', 'procenat_izvedenih_radova']);
        });
    }
};
