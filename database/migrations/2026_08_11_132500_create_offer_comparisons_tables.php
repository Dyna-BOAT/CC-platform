<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_comparisons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('tender_id')->nullable()->constrained('tenders')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->string('predmer_drive_file_id', 128)->nullable();
            $table->string('predmer_name')->nullable();
            $table->string('predmer_url', 1000)->nullable();
            $table->string('status', 32)->default('draft'); // draft|processing|ready|failed
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['tender_id', 'created_at']);
            $table->index(['project_id', 'created_at']);
            $table->index(['status']);
        });

        Schema::create('offer_comparison_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_comparison_id')->constrained('offer_comparisons')->cascadeOnDelete();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->string('label')->nullable();
            $table->string('drive_file_id', 128)->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_url', 1000)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['offer_comparison_id', 'sort_order']);
        });

        Schema::create('offer_comparison_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_comparison_id')->constrained('offer_comparisons')->cascadeOnDelete();
            $table->string('match_key', 191);
            $table->string('sifra', 128)->nullable();
            $table->string('redni_broj', 64)->nullable();
            $table->text('opis')->nullable();
            $table->string('jm', 64)->nullable();
            $table->decimal('predmer_kolicina', 18, 4)->nullable();
            $table->decimal('predmer_cena', 18, 4)->nullable();
            $table->decimal('predmer_ukupno', 18, 4)->nullable();
            $table->boolean('in_predmer')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['offer_comparison_id', 'sort_order']);
            $table->index(['offer_comparison_id', 'match_key']);
        });

        Schema::create('offer_comparison_line_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_comparison_line_id')->constrained('offer_comparison_lines')->cascadeOnDelete();
            $table->foreignId('offer_comparison_bid_id')->constrained('offer_comparison_bids')->cascadeOnDelete();
            // ok | changed | missing | added
            $table->string('status', 16)->default('missing');
            $table->decimal('kolicina', 18, 4)->nullable();
            $table->decimal('cena', 18, 4)->nullable();
            $table->decimal('ukupno', 18, 4)->nullable();
            $table->text('opis')->nullable();
            $table->timestamps();

            $table->unique(['offer_comparison_line_id', 'offer_comparison_bid_id'], 'oclv_line_bid_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_line_values');
        Schema::dropIfExists('offer_comparison_lines');
        Schema::dropIfExists('offer_comparison_bids');
        Schema::dropIfExists('offer_comparisons');
    }
};
