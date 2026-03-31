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
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->string('email')->nullable()->after('naziv');
            $table->enum('tip', ['investitor', 'podizvodjac', 'dobavljac'])->nullable()->after('identifikacioni_broj');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropColumn(['email', 'tip']);
        });
    }
};