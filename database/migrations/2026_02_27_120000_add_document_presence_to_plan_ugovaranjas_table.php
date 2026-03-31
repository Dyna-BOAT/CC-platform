<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('plan_ugovaranjas')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                if (!Schema::hasColumn('plan_ugovaranjas', 'sporazum_bznr_present')) {
                    $table->boolean('sporazum_bznr_present')->default(false)->after('odobreni_kooperanti');
                }
                if (!Schema::hasColumn('plan_ugovaranjas', 'uputstvo_upravljanje_otpadom_present')) {
                    $table->boolean('uputstvo_upravljanje_otpadom_present')->default(false)->after('sporazum_bznr_present');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('plan_ugovaranjas')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                if (Schema::hasColumn('plan_ugovaranjas', 'uputstvo_upravljanje_otpadom_present')) {
                    $table->dropColumn('uputstvo_upravljanje_otpadom_present');
                }
                if (Schema::hasColumn('plan_ugovaranjas', 'sporazum_bznr_present')) {
                    $table->dropColumn('sporazum_bznr_present');
                }
            });
        }
    }
};
