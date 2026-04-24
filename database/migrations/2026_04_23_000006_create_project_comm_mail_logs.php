<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_comm_mail_rfi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('project_comm_mail_rfc', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('project_comm_mail_ms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('project_comm_mail_mts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('project_comm_mail_trm', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('project_comm_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('message_table', 64); // e.g. project_comm_mail_rfi
            $table->unsignedBigInteger('message_id');
            $table->string('original_name', 512);
            $table->string('mime', 255)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('storage_disk', 50)->default('public');
            $table->string('path', 1024);
            $table->string('url', 1024)->nullable();
            $table->timestamps();

            $table->index(['message_table', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comm_attachments');
        Schema::dropIfExists('project_comm_mail_trm');
        Schema::dropIfExists('project_comm_mail_mts');
        Schema::dropIfExists('project_comm_mail_ms');
        Schema::dropIfExists('project_comm_mail_rfc');
        Schema::dropIfExists('project_comm_mail_rfi');
    }
};

