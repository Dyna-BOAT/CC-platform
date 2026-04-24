<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_comm_mail_obavestenja', function (Blueprint $table) {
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

        Schema::create('project_comm_mail_dopisi', function (Blueprint $table) {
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

        Schema::create('project_comm_mail_td', function (Blueprint $table) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comm_mail_td');
        Schema::dropIfExists('project_comm_mail_dopisi');
        Schema::dropIfExists('project_comm_mail_obavestenja');
    }
};

