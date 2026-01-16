<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tender_ponudas', function (Blueprint $table) {
            $table->enum('valuta', ['RSD', 'EUR'])->default('RSD')->after('vrednost');
        });
    }

    public function down(): void
    {
        Schema::table('tender_ponudas', function (Blueprint $table) {
            $table->dropColumn('valuta');
        });
    }
};
