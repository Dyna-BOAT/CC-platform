<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenders')) {
            return;
        }

        Schema::table('tenders', function (Blueprint $table) {
            if (!Schema::hasColumn('tenders', 'tep0_osnovni_parametri')) {
                $table->text('tep0_osnovni_parametri')->nullable();
            }
            if (!Schema::hasColumn('tenders', 'tep0_ocekivani_prihod')) {
                $table->text('tep0_ocekivani_prihod')->nullable();
            }
            if (!Schema::hasColumn('tenders', 'tep0_ocekivani_trosak')) {
                $table->text('tep0_ocekivani_trosak')->nullable();
            }
            if (!Schema::hasColumn('tenders', 'tep0_planirani_pokazatelji')) {
                $table->text('tep0_planirani_pokazatelji')->nullable();
            }
            if (!Schema::hasColumn('tenders', 'tep0_opsti_trosak_gradilista')) {
                $table->text('tep0_opsti_trosak_gradilista')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('tenders')) {
            return;
        }

        Schema::table('tenders', function (Blueprint $table) {
            $cols = [
                'tep0_osnovni_parametri',
                'tep0_ocekivani_prihod',
                'tep0_ocekivani_trosak',
                'tep0_planirani_pokazatelji',
                'tep0_opsti_trosak_gradilista',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('tenders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
