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
                if (!Schema::hasColumn('communication_plans', 'inactive')) {
                    $table->boolean('inactive')->default(false)->after('user_id');
                    $table->index('inactive');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('communication_plans') && Schema::hasColumn('communication_plans', 'inactive')) {
            Schema::table('communication_plans', function (Blueprint $table) {
                $table->dropIndex(['inactive']);
                $table->dropColumn('inactive');
            });
        }
    }
};

