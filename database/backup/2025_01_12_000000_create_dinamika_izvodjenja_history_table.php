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
        Schema::create('dinamika_izvodjenja_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_id')->constrained('plan_ugovaranjas')->onDelete('cascade');
            $table->integer('verzija_br')->default(1);
            
            // Stare vrednosti (pre izmene)
            $table->date('pocetak_ir_old')->nullable();
            $table->date('kraj_ir_old')->nullable();
            $table->text('opis_radova_old')->nullable();
            $table->decimal('vrednost_radova_old', 15, 2)->nullable();
            $table->text('napomene_old')->nullable();
            
            // Nove vrednosti (posle izmene)
            $table->date('pocetak_ir_new')->nullable();
            $table->date('kraj_ir_new')->nullable();
            $table->text('opis_radova_new')->nullable();
            $table->decimal('vrednost_radova_new', 15, 2)->nullable();
            $table->text('napomene_new')->nullable();
            
            // Metadata
            $table->string('change_type')->default('import'); // 'import', 'manual_edit'
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dinamika_izvodjenja_history');
    }
};
