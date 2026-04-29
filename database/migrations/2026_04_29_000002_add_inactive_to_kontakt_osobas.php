<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kontakt_osobas')) return;
        if (Schema::hasColumn('kontakt_osobas', 'inactive')) return;

        Schema::table('kontakt_osobas', function (Blueprint $table) {
            $table->boolean('inactive')->default(false)->after('pozicija');
            $table->index('inactive');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('kontakt_osobas')) return;
        if (!Schema::hasColumn('kontakt_osobas', 'inactive')) return;

        Schema::table('kontakt_osobas', function (Blueprint $table) {
            $table->dropIndex(['inactive']);
            $table->dropColumn('inactive');
        });
    }
};

