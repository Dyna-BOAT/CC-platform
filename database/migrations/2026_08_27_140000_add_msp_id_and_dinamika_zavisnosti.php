<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
                $column = $table->unsignedInteger('msp_id')->nullable();
                if (Schema::hasColumn('dinamika_izvodjenjas', 'sifra')) {
                    $column->after('sifra');
                }
            }
        });

        if (Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')
            && ! Schema::hasIndex('dinamika_izvodjenjas', 'dinamika_msp_lookup')
        ) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->unique(['project_id', 'verzija_br', 'msp_id'], 'dinamika_msp_lookup');
            });
        }

        if (Schema::hasTable('dinamika_zavisnosti')) {
            return;
        }

        Schema::create('dinamika_zavisnosti', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_dinamika_id');
            $table->unsignedBigInteger('to_dinamika_id');
            $table->string('type', 2)->default('FS');
            $table->integer('lag_days')->default(0);
            $table->timestamps();

            $table->unique(['from_dinamika_id', 'to_dinamika_id', 'type'], 'dinamika_zavisnost_unique');
            $table->index('to_dinamika_id');

            $table->foreign('from_dinamika_id')
                ->references('id')->on('dinamika_izvodjenjas')
                ->cascadeOnDelete();
            $table->foreign('to_dinamika_id')
                ->references('id')->on('dinamika_izvodjenjas')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dinamika_zavisnosti');

        if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasIndex('dinamika_izvodjenjas', 'dinamika_msp_lookup')) {
                $table->dropUnique('dinamika_msp_lookup');
            }
            $table->dropColumn('msp_id');
        });
    }
};
