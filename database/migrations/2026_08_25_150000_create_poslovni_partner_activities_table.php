<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('poslovni_partner_activities')) {
            return;
        }

        Schema::create('poslovni_partner_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poslovni_partner_id')
                ->constrained('poslovni_partners')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('kontakt_osoba_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('comment')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['poslovni_partner_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index('kontakt_osoba_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poslovni_partner_activities');
    }
};
