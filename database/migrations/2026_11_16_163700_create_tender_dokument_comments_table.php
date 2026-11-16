<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tender_dokument_comments')) {
            return;
        }

        Schema::create('tender_dokument_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->string('source_path', 500);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['tender_id', 'source_path'], 'tender_dokument_comments_tender_path_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_dokument_comments');
    }
};
