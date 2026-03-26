<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                $table->unsignedBigInteger('copied_from_id')->nullable()->after('nadlezni_dinamika_id');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'is_changed')) {
                $table->boolean('is_changed')->default(false)->after('copied_from_id');
            }
        });

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            // Self-referencing FK for traceability (copy lineage)
            if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                $table->index('copied_from_id', 'dinamika_copied_from_id_idx');
                $table->foreign('copied_from_id', 'dinamika_copied_from_id_fk')
                    ->references('id')
                    ->on('dinamika_izvodjenjas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                $table->dropForeign('dinamika_copied_from_id_fk');
                $table->dropIndex('dinamika_copied_from_id_idx');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'is_changed')) {
                $table->dropColumn('is_changed');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                $table->dropColumn('copied_from_id');
            }
        });
    }
};

