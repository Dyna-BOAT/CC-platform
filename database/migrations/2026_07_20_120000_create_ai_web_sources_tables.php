<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_allowed_domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 255)->unique();
            $table->boolean('enabled')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('ai_web_sources', function (Blueprint $table) {
            $table->id();
            $table->string('url', 2048);
            $table->string('domain', 255)->index();
            $table->string('title', 512)->nullable();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->string('collection_key', 64)->default('web')->index();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('last_fetched_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->unsignedBigInteger('ai_document_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique('url');
        });

        if (Schema::hasTable('ai_allowed_domains')) {
            $now = now();
            foreach (['paragraf.rs', 'mgsi.gov.rs'] as $domain) {
                DB::table('ai_allowed_domains')->insertOrIgnore([
                    'domain' => $domain,
                    'enabled' => true,
                    'notes' => 'Početni whitelist',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_web_sources');
        Schema::dropIfExists('ai_allowed_domains');
    }
};
