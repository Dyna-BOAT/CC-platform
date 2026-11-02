<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_comm_mail_comments')) {
            return;
        }

        Schema::create('project_comm_mail_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->index();
            $table->string('message_table', 64)->index();
            $table->unsignedBigInteger('message_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->text('body');
            $table->string('signature_name', 255)->nullable();
            $table->timestamps();

            $table->index(['message_table', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comm_mail_comments');
    }
};
