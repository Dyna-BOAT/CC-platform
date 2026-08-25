<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'trajanje')) {
                $table->string('trajanje')->nullable()->after('kraj_ir');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'prethodnici')) {
                $table->text('prethodnici')->nullable()->after('trajanje');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'naslednici')) {
                $table->text('naslednici')->nullable()->after('prethodnici');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            foreach (['naslednici', 'prethodnici', 'trajanje'] as $col) {
                if (Schema::hasColumn('dinamika_izvodjenjas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
