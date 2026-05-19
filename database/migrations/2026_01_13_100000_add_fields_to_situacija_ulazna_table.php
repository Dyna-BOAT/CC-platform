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
        if (!Schema::hasTable('situacija_ulazna')) {
            return;
        }

        Schema::table('situacija_ulazna', function (Blueprint $table) {
            if (!Schema::hasColumn('situacija_ulazna', 'datum_izdavanja')) {
                $table->date('datum_izdavanja')->nullable();
            }
            if (!Schema::hasColumn('situacija_ulazna', 'datum_naplate')) {
                $table->date('datum_naplate')->nullable();
            }
            if (!Schema::hasColumn('situacija_ulazna', 'valuta')) {
                $table->string('valuta')->default('RSD');
            }
            if (!Schema::hasColumn('situacija_ulazna', 'procenat_izvedenih_radova')) {
                $table->decimal('procenat_izvedenih_radova', 5, 2)->nullable();
            }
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
