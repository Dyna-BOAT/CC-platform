<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_photo_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('google_media_id', 191);
            $table->string('filename')->nullable();
            $table->string('mime', 120)->nullable();
            $table->string('disk_path');
            $table->date('week_start')->nullable();
            $table->boolean('is_report_attachment')->default(false);
            $table->timestamp('picked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'project_id', 'google_media_id'], 'report_photos_user_project_media');
            $table->index(['project_id', 'week_start', 'is_report_attachment'], 'report_photos_week_flag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_photo_attachments');
    }
};
