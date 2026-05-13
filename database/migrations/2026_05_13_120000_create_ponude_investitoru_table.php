<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ponude_investitoru', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('investitor_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->nullOnDelete();

            $table->string('naslov');
            $table->text('predmet')->nullable();
            $table->text('napomene')->nullable();
            $table->decimal('vrednost', 18, 2)->nullable();
            $table->string('valuta', 10)->nullable();
            $table->date('rok_vazenja')->nullable();

            $table->enum('status', ['poslata', 'odobrena', 'odbijena'])->default('poslata');
            $table->text('status_napomena')->nullable();
            $table->timestamp('datum_slanja')->nullable();
            $table->timestamp('datum_odgovora')->nullable();

            $table->string('email_to')->nullable();
            $table->string('email_cc')->nullable();
            $table->string('email_subject')->nullable();
            $table->longText('email_body')->nullable();

            $table->string('google_drive_file_id')->nullable();
            $table->string('lokalni_attach_path')->nullable();

            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('status_changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index('investitor_partner_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ponude_investitoru');
    }
};
