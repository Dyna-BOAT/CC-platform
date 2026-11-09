<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tender_ponudas') || Schema::hasColumn('tender_ponudas', 'prihvacena')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            $table->string('prihvacena', 2)->default('ne');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('tender_ponudas', 'prihvacena')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            $table->dropColumn('prihvacena');
        });
    }
};
