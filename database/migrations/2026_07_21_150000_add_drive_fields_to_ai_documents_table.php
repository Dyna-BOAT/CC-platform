<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_documents', function (Blueprint $table) {
            $table->string('content_hash', 64)->nullable()->index();
            $table->string('mime_type', 128)->nullable();
            $table->string('drive_path')->nullable();
            $table->unsignedBigInteger('drive_size')->nullable();
            $table->timestamp('drive_modified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_documents', function (Blueprint $table) {
            $table->dropColumn([
                'content_hash',
                'mime_type',
                'drive_path',
                'drive_size',
                'drive_modified_at',
            ]);
        });
    }
};
