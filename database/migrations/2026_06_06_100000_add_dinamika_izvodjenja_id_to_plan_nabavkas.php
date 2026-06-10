<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (! Schema::hasColumn('plan_nabavkas', 'dinamika_izvodjenja_id')) {
                $table->foreignId('dinamika_izvodjenja_id')
                    ->nullable()
                    ->after('copied_from_id')
                    ->constrained('dinamika_izvodjenjas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_nabavkas', 'dinamika_izvodjenja_id')) {
                $table->dropForeign(['dinamika_izvodjenja_id']);
                $table->dropColumn('dinamika_izvodjenja_id');
            }
        });
    }
};
