<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->unsignedInteger('broj_dana_placanja')->nullable();
            $table->date('datum_placanja')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropColumn(['broj_dana_placanja', 'datum_placanja']);
        });
    }
};

