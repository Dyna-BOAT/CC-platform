<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_zapisnici', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->date('meeting_date')->nullable();
            $table->string('location')->nullable();
            $table->text('participants')->nullable();
            $table->longText('transcript')->nullable();
            $table->longText('agenda')->nullable();
            $table->longText('conclusions')->nullable();
            $table->longText('action_items')->nullable();
            $table->string('whisper_job_id', 64)->nullable();
            $table->string('whisper_status', 32)->nullable();
            $table->string('audio_path')->nullable();
            $table->string('audio_original_name')->nullable();
            $table->json('attachments')->nullable();
            $table->string('export_format', 16)->default('docx'); // docx | pdf
            $table->string('status', 32)->default('draft'); // draft|transcribing|transcribed|ready
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_zapisnici');
    }
};
