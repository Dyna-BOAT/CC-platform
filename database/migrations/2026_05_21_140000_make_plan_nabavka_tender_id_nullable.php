<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('plan_nabavkas') || !Schema::hasColumn('plan_nabavkas', 'tender_id')) {
            return;
        }

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            $table->dropForeign(['tender_id']);
        });

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            $table->unsignedBigInteger('tender_id')->nullable()->change();
            $table->foreign('tender_id')->references('id')->on('tenders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('plan_nabavkas')) {
            return;
        }

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            $table->dropForeign(['tender_id']);
        });

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            $table->unsignedBigInteger('tender_id')->nullable(false)->change();
            $table->foreign('tender_id')->references('id')->on('tenders')->cascadeOnDelete();
        });
    }
};
