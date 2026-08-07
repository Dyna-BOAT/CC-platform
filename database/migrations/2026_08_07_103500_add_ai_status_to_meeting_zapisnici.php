<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->string('ai_status', 32)->nullable()->after('whisper_status');
            $table->text('ai_error')->nullable()->after('ai_status');
        });
    }

    public function down(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->dropColumn(['ai_status', 'ai_error']);
        });
    }
};
