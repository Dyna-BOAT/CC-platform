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

        $hasOld = Schema::hasColumn('dinamika_izvodjenjas', 'akcizacioni_trosak');
        $hasNew = Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak');

        if ($hasOld && ! $hasNew) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->renameColumn('akcizacioni_trosak', 'akvizacioni_trosak');
            });

            return;
        }

        if (! $hasNew) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->boolean('akvizacioni_trosak')->default(false)->after('label')->index();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak')) {
            return;
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'akcizacioni_trosak')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->renameColumn('akvizacioni_trosak', 'akcizacioni_trosak');
        });
    }
};
