<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_ugovaranjas', 'valuta')) {
                $table->string('valuta', 10)->nullable()->after('vrednost_radova');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_ugovaranjas', 'valuta')) {
                $table->dropColumn('valuta');
            }
        });
    }
};

