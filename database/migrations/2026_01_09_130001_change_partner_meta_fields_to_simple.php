<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            // Add text fields alongside existing FK columns
            $table->string('kadrovski_potencijal')->nullable();
            $table->string('inostranstvo')->nullable();
            $table->string('fleksibilnost_placanja')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropColumn(['kadrovski_potencijal', 'inostranstvo', 'fleksibilnost_placanja']);
        });
    }
};
