<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_ugovaranjas', 'jedinica_mere')) {
                $table->string('jedinica_mere', 50)->nullable()->after('vrednost_radova');
            }

            if (!Schema::hasColumn('plan_ugovaranjas', 'kolicina')) {
                $table->decimal('kolicina', 18, 3)->nullable()->after('jedinica_mere');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_ugovaranjas', 'kolicina')) {
                $table->dropColumn('kolicina');
            }

            if (Schema::hasColumn('plan_ugovaranjas', 'jedinica_mere')) {
                $table->dropColumn('jedinica_mere');
            }
        });
    }
};
