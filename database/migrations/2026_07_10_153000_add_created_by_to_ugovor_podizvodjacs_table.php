<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            if (! Schema::hasColumn('ugovor_podizvodjacs', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('plan_ugovaranja_id')->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            if (Schema::hasColumn('ugovor_podizvodjacs', 'created_by')) {
                $table->dropIndex(['created_by']);
                $table->dropColumn('created_by');
            }
        });
    }
};
