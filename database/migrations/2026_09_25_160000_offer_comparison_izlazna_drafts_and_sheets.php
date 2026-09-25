<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_bids') && ! Schema::hasColumn('offer_comparison_bids', 'selected_sheets')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->json('selected_sheets')->nullable()->after('sort_order');
            });
        }

        if (! Schema::hasTable('offer_comparison_izlazna_drafts')) {
            Schema::create('offer_comparison_izlazna_drafts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('offer_comparison_id')->constrained('offer_comparisons')->cascadeOnDelete();
                $table->unsignedInteger('version_no');
                $table->string('status', 32)->default('draft'); // draft|ready_to_publish|published
                $table->json('snapshot_json')->nullable();
                $table->string('predmer_disk_path', 500)->nullable();
                $table->string('predracun_disk_path', 500)->nullable();
                $table->string('predmer_original_name')->nullable();
                $table->string('predracun_original_name')->nullable();
                $table->decimal('total', 18, 4)->nullable();
                $table->foreignId('tender_ponuda_id')->nullable()->constrained('tender_ponudas')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['offer_comparison_id', 'version_no'], 'oc_izlazna_draft_version_unique');
                $table->index(['offer_comparison_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_izlazna_drafts');

        if (Schema::hasTable('offer_comparison_bids') && Schema::hasColumn('offer_comparison_bids', 'selected_sheets')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->dropColumn('selected_sheets');
            });
        }
    }
};
