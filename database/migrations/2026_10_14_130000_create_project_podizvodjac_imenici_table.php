<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_podizvodjac_imenici', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('poslovni_partners')->cascadeOnDelete();
            $table->foreignId('kontakt_id')->nullable()->constrained('kontakt_osobas')->cascadeOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'partner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_podizvodjac_imenici');
    }
};
