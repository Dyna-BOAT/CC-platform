<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_licna_kartas')) {
            return;
        }

        Schema::table('project_licna_kartas', function (Blueprint $table) {
            if (! Schema::hasColumn('project_licna_kartas', 'op_lokacija')) {
                $table->text('op_lokacija')->nullable()->after('project_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('project_licna_kartas')) {
            return;
        }

        Schema::table('project_licna_kartas', function (Blueprint $table) {
            if (Schema::hasColumn('project_licna_kartas', 'op_lokacija')) {
                $table->dropColumn('op_lokacija');
            }
        });
    }
};
