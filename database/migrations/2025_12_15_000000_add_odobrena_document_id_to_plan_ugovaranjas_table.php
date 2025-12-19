<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrena_document_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            $table->dropColumn('odobrena_document_id');
        });
    }
};