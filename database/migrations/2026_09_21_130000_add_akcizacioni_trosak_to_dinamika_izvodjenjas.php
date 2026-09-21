<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'akcizacioni_trosak')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->boolean('akcizacioni_trosak')->default(false)->after('label')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'akcizacioni_trosak')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropIndex(['akcizacioni_trosak']);
            $table->dropColumn('akcizacioni_trosak');
        });
    }
};
