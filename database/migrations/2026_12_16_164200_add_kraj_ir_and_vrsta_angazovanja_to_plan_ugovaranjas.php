<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plan_ugovaranjas', 'kraj_ir')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->date('kraj_ir')->nullable();
            });
        }

        if (! Schema::hasColumn('plan_ugovaranjas', 'vrsta_angazovanja')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->string('vrsta_angazovanja')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plan_ugovaranjas', 'vrsta_angazovanja')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->dropColumn('vrsta_angazovanja');
            });
        }

        if (Schema::hasColumn('plan_ugovaranjas', 'kraj_ir')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->dropColumn('kraj_ir');
            });
        }
    }
};
