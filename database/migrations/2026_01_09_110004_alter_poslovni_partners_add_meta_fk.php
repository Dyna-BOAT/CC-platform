<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->foreignId('kadrovski_potencijal_id')->nullable()->constrained('kadrovski_potencijali');
            $table->foreignId('inostranstvo_opcija_id')->nullable()->constrained('inostranstvo_opcije');
            $table->foreignId('fleksibilnost_placanja_opcija_id')->nullable()->constrained('fleksibilnost_placanja_opcije');
        });
    }
    public function down(): void {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kadrovski_potencijal_id');
            $table->dropConstrainedForeignId('inostranstvo_opcija_id');
            $table->dropConstrainedForeignId('fleksibilnost_placanja_opcija_id');
        });
    }
};
