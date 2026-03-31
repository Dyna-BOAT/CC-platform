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
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->unsignedBigInteger('nadlezni_dinamika_id')->nullable()->after('plan_ugovaranja_id');
            
            $table->foreign('nadlezni_dinamika_id')
                ->references('id')
                ->on('dinamika_izvodjenjas')
                ->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropForeign(['nadlezni_dinamika_id']);
            $table->dropColumn('nadlezni_dinamika_id');
        });
    }
};
