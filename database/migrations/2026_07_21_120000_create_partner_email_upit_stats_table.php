<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::create('partner_email_upit_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poslovni_partner_id')
                ->constrained('poslovni_partners')
                ->cascadeOnDelete();
            $table->string('email', 255);
            $table->unsignedInteger('sent_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['poslovni_partner_id', 'email'], 'partner_email_upit_unique');
            $table->index(['poslovni_partner_id', 'sent_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_email_upit_stats');
    }
};
