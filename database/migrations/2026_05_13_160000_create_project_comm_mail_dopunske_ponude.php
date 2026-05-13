<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_comm_mail_dopunske_ponude')) {
            return;
        }

        Schema::create('project_comm_mail_dopunske_ponude', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('sent_by')->constrained('users')->cascadeOnDelete();
            $table->string('to_email', 255);
            $table->string('to_name', 255)->nullable();
            $table->string('to_position', 255)->nullable();
            $table->string('subject', 255);
            $table->longText('body');
            $table->string('status', 30)->default('poslato');
            $table->dateTime('reminder_at')->nullable();
            $table->dateTime('reminder_sent_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('reminder_at');
            $table->index('reminder_sent_at');
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comm_mail_dopunske_ponude');
    }
};
