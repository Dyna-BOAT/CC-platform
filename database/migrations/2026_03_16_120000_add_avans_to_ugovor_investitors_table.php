<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ugovor_investitors', 'avans')) {
            Schema::table('ugovor_investitors', function (Blueprint $table) {
                $table->unsignedInteger('avans')
                    ->nullable()
                    ->after('valuta_placanja');
            });
        }
    }

    public function down(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->dropColumn('avans');
        });
    }
};

