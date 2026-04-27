<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lista_ponudas')) return;

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (!Schema::hasColumn('lista_ponudas', 'revidovanje')) {
                $table->boolean('revidovanje')->default(false)->after('finalna');
                $table->index('revidovanje');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('lista_ponudas')) return;
        if (!Schema::hasColumn('lista_ponudas', 'revidovanje')) return;

        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->dropIndex(['revidovanje']);
            $table->dropColumn('revidovanje');
        });
    }
};

