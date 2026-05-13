<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (!Schema::hasColumn('ponude_investitoru', 'pozicija_radova_id')) {
                $table->foreignId('pozicija_radova_id')
                    ->nullable()
                    ->after('vrsta_radova_id')
                    ->constrained('pozicija_radovas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (Schema::hasColumn('ponude_investitoru', 'pozicija_radova_id')) {
                $table->dropConstrainedForeignId('pozicija_radova_id');
            }
        });
    }
};
