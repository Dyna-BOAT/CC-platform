<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (!Schema::hasColumn('ponude_investitoru', 'vrsta_radova_id')) {
                $table->foreignId('vrsta_radova_id')
                    ->nullable()
                    ->after('grupa_radova_id')
                    ->constrained('vrsta_radovas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponude_investitoru', function (Blueprint $table) {
            if (Schema::hasColumn('ponude_investitoru', 'vrsta_radova_id')) {
                $table->dropConstrainedForeignId('vrsta_radova_id');
            }
        });
    }
};
