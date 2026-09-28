<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('offer_comparison_bids')) {
            return;
        }

        if (! Schema::hasColumn('offer_comparison_bids', 'lista_ponuda_id')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->foreignId('lista_ponuda_id')
                    ->nullable()
                    ->after('poslovni_partner_id')
                    ->constrained('lista_ponudas')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('offer_comparison_bids', 'tip_angazovanja')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->string('tip_angazovanja', 32)->nullable()->after('label');
            });
        }

        if (! Schema::hasColumn('offer_comparison_bids', 'meta')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->json('meta')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('offer_comparison_bids')) {
            return;
        }

        if (Schema::hasColumn('offer_comparison_bids', 'lista_ponuda_id')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->dropConstrainedForeignId('lista_ponuda_id');
            });
        }

        if (Schema::hasColumn('offer_comparison_bids', 'tip_angazovanja')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->dropColumn('tip_angazovanja');
            });
        }

        if (Schema::hasColumn('offer_comparison_bids', 'meta')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                $table->dropColumn('meta');
            });
        }
    }
};
