<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('communication_plans')) {
            Schema::table('communication_plans', function (Blueprint $table) {
                if (! Schema::hasColumn('communication_plans', 'tender_id')) {
                    $table->unsignedBigInteger('tender_id')->nullable()->index();
                }
                if (! Schema::hasColumn('communication_plans', 'user_id')) {
                    $table->unsignedBigInteger('user_id')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('tenders') && ! Schema::hasColumn('tenders', 'status')) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->string('status')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('communication_plans')) {
            Schema::table('communication_plans', function (Blueprint $table) {
                if (Schema::hasColumn('communication_plans', 'tender_id')) {
                    $table->dropIndex(['tender_id']);
                    $table->dropColumn('tender_id');
                }
                if (Schema::hasColumn('communication_plans', 'user_id')) {
                    $table->dropIndex(['user_id']);
                    $table->dropColumn('user_id');
                }
            });
        }

        if (Schema::hasTable('tenders') && Schema::hasColumn('tenders', 'status')) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
