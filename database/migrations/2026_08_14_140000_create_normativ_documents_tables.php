<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('normativ_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('original_name');
            $table->string('file_path');
            $table->string('file_hash', 64)->unique();
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('edition', 120)->nullable();
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedInteger('page_count')->nullable();
            $table->unsignedInteger('pages_processed')->default(0);
            $table->unsignedBigInteger('chars_extracted')->default(0);
            $table->unsignedInteger('qdrant_chunks')->nullable();
            $table->unsignedInteger('current_page')->nullable();
            $table->text('error')->nullable();
            $table->unsignedBigInteger('ai_document_id')->nullable()->index();
            $table->unsignedBigInteger('uploaded_by')->nullable()->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('normativ_document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('normativ_document_id')
                ->constrained('normativ_documents')
                ->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->longText('content')->nullable();
            $table->unsignedInteger('char_count')->default(0);
            $table->string('status', 24)->default('completed')->index();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(
                ['normativ_document_id', 'page_number'],
                'normativ_pages_document_page_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('normativ_document_pages');
        Schema::dropIfExists('normativ_documents');
    }
};
