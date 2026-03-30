<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_ugovaranjas') && !Schema::hasColumn('plan_ugovaranjas', 'dopunska_ponuda')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->boolean('dopunska_ponuda')->default(false)->after('vrsta_obracuna');
            });
        }

        if (Schema::hasTable('dinamika_izvodjenjas') && !Schema::hasColumn('dinamika_izvodjenjas', 'dopunska_ponuda')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->boolean('dopunska_ponuda')->default(false)->after('odobrena_lista_ponuda_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('plan_ugovaranjas') && Schema::hasColumn('plan_ugovaranjas', 'dopunska_ponuda')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->dropColumn('dopunska_ponuda');
            });
        }

        if (Schema::hasTable('dinamika_izvodjenjas') && Schema::hasColumn('dinamika_izvodjenjas', 'dopunska_ponuda')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->dropColumn('dopunska_ponuda');
            });
        }
    }
};

