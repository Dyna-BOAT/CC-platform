<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->string('manual_docx_path')->nullable()->after('audio_original_name');
            $table->string('manual_docx_original_name')->nullable()->after('manual_docx_path');
            $table->timestamp('manual_docx_uploaded_at')->nullable()->after('manual_docx_original_name');
        });
    }

    public function down(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->dropColumn([
                'manual_docx_path',
                'manual_docx_original_name',
                'manual_docx_uploaded_at',
            ]);
        });
    }
};
