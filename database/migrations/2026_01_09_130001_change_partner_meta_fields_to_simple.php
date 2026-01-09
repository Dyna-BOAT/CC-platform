<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['kadrovski_potencijal_id']);
            $table->dropForeign(['inostranstvo_opcija_id']);
            $table->dropForeign(['fleksibilnost_placanja_opcija_id']);
            
            // Drop FK columns
            $table->dropColumn(['kadrovski_potencijal_id', 'inostranstvo_opcija_id', 'fleksibilnost_placanja_opcija_id']);
            
            // Add simple text fields
            $table->string('kadrovski_potencijal')->nullable();
            $table->string('inostranstvo')->nullable();
            $table->string('fleksibilnost_placanja')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropColumn(['kadrovski_potencijal', 'inostranstvo', 'fleksibilnost_placanja']);
            
            $table->foreignId('kadrovski_potencijal_id')->nullable()->constrained('kadrovski_potencijali')->onDelete('set null');
            $table->foreignId('inostranstvo_opcija_id')->nullable()->constrained('inostranstvo_opcije')->onDelete('set null');
            $table->foreignId('fleksibilnost_placanja_opcija_id')->nullable()->constrained('fleksibilnost_placanja_opcije')->onDelete('set null');
        });
    }
};
