<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }
        if (Schema::hasColumn('ugovor_gk_kolicinas', 'zatvorena')) {
            return;
        }

        Schema::table('ugovor_gk_kolicinas', function (Blueprint $table) {
            $table->boolean('zatvorena')->default(false);
            $table->timestamp('zatvorena_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }
        if (! Schema::hasColumn('ugovor_gk_kolicinas', 'zatvorena')) {
            return;
        }

        Schema::table('ugovor_gk_kolicinas', function (Blueprint $table) {
            $table->dropColumn(['zatvorena', 'zatvorena_at']);
        });
    }
};
