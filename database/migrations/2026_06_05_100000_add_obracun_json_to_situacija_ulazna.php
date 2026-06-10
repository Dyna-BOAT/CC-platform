<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('situacija_ulazna') && ! Schema::hasColumn('situacija_ulazna', 'obracun_json')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                $table->json('obracun_json')->nullable()->after('vrednost');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('situacija_ulazna') && Schema::hasColumn('situacija_ulazna', 'obracun_json')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                $table->dropColumn('obracun_json');
            });
        }
    }
};
