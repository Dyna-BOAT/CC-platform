<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->string('document_type', 64)->default('document')->index();
            $table->string('source', 64)->default('mysql')->index();
            $table->string('external_id')->nullable()->index();
            $table->string('title')->nullable();
            $table->longText('content')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 32)->default('active')->index();
            $table->string('collection_key', 64)->default('documents')->index();
            $table->timestamps();
        });

        Schema::create('ai_processing_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id')->nullable()->index();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->string('status', 32)->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('chunks')->nullable();
            $table->unsignedInteger('tokens')->nullable();
            $table->unsignedInteger('duration')->nullable()->comment('seconds');
            $table->timestamps();
        });

        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
        Schema::dropIfExists('ai_processing_logs');
        Schema::dropIfExists('ai_documents');
    }
};
