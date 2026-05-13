<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (!Schema::hasColumn('ponude_investitoru', 'dopunska_ponuda')) {
                $table->boolean('dopunska_ponuda')->default(false)->after('napomene');
            }
            if (!Schema::hasColumn('ponude_investitoru', 'dinamika_izvodjenja_id')) {
                $table->foreignId('dinamika_izvodjenja_id')
                    ->nullable()
                    ->after('pozicija_radova_id')
                    ->constrained('dinamika_izvodjenjas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (Schema::hasColumn('ponude_investitoru', 'dinamika_izvodjenja_id')) {
                $table->dropConstrainedForeignId('dinamika_izvodjenja_id');
            }
            if (Schema::hasColumn('ponude_investitoru', 'dopunska_ponuda')) {
                $table->dropColumn('dopunska_ponuda');
            }
        });
    }
};
