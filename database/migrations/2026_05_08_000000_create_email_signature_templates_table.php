<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('email_signature_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Slika iznad tekstualnog dela (npr. logo / brand banner)
            $table->string('header_image')->nullable();
            // Slika ispod tekstualnog dela (npr. mesecni vizual)
            $table->string('footer_image')->nullable();
            // Glavni tekstualni paragraf koji dizajner menja svakog meseca
            $table->text('body_html')->nullable();
            // Naziv linka i URL (npr. "Learn more:", https://...)
            $table->string('learn_more_text')->nullable();
            $table->string('learn_more_url')->nullable();
            // Samo jedan sablon je aktivan u jednom trenutku
            $table->boolean('is_active')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_signature_templates');
    }
};
