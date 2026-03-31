<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->enum('status_verzije', ['draft', 'confirmed'])->default('draft')->after('verzija_br');
            $table->timestamp('potvrdjena_verzija_at')->nullable()->after('status_verzije');
            $table->unsignedBigInteger('potvrdio_user_id')->nullable()->after('potvrdjena_verzija_at');
            
            $table->foreign('potvrdio_user_id')
                ->references('id')
                ->on('users')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropForeign(['potvrdio_user_id']);
            $table->dropColumn(['status_verzije', 'potvrdjena_verzija_at', 'potvrdio_user_id']);
        });
    }
};
