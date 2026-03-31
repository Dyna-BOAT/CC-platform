<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tender_ponudas', 'valuta')) {
            Schema::table('tender_ponudas', function (Blueprint $table) {
                $table->enum('valuta', ['RSD', 'EUR'])->default('RSD')->after('vrednost');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tender_ponudas', 'valuta')) {
            Schema::table('tender_ponudas', function (Blueprint $table) {
                $table->dropColumn('valuta');
            });
        }
    }
};
