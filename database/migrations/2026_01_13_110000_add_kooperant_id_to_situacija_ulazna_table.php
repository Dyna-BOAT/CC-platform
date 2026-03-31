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
        Schema::table('situacija_ulazna', function (Blueprint $table) {
            if (!Schema::hasColumn('situacija_ulazna', 'kooperant_id')) {
                $table->foreignId('kooperant_id')->nullable()->constrained('poslovni_partners')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('situacija_ulazna', function (Blueprint $table) {
            $table->dropForeignKeyIfExists('situacija_ulazna_kooperant_id_foreign');
            $table->dropColumn('kooperant_id');
        });
    }
};
