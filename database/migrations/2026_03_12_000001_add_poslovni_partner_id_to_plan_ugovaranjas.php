<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->unsignedBigInteger('poslovni_partner_id')->nullable()->after('kooperant');
            $table->foreign('poslovni_partner_id')->references('id')->on('poslovni_partners')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->dropForeign(['poslovni_partner_id']);
            $table->dropColumn('poslovni_partner_id');
        });
    }
};
