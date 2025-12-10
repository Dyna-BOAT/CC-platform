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
        if (!Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::create(
                'dinamika_izvodjenjas',
                function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                    $table->foreignId('tender_id')->nullable()->constrained()->nullOnDelete();
                    $table->string('user_id');
                    $table->foreignId('plan_ugovaranja_id')->nullable()->constrained()->nullOnDelete();

                    $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->nullOnDelete();
                    $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas')->nullOnDelete();
                    $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radovas')->nullOnDelete();

                    $table->string('opis_radova', 255)->nullable();
                    $table->string('napomene', 255)->nullable();

                    $table->date('pocetak_ir')->nullable();
                    $table->date('kraj_ir')->nullable();
                    $table->date('realni_pocetak')->nullable();
                    $table->date('realni_kraj')->nullable();

                    $table->string('status_aktivnosti', 50)->nullable();
                    $table->decimal('planirana_vrednost_radova', 15, 2)->nullable();
                    $table->integer('verzija_br')->default(1);

                    $table->timestamps();

                    $table->index(['plan_ugovaranja_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id']);
                }
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dinamika_izvodjenjas');
    }
};
