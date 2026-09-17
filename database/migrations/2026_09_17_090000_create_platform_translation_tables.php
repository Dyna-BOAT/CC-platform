<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_languages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 100);
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_active')->default(false)->index();
            $table->unsignedInteger('current_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_translation_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 190)->unique();
            $table->text('sr_text');
            $table->string('context', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('platform_translation_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_language_id')->constrained('platform_languages')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('filename')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['platform_language_id', 'version'], 'platform_language_version_unique');
        });

        Schema::create('platform_translation_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_language_id')->constrained('platform_languages')->cascadeOnDelete();
            $table->foreignId('platform_translation_key_id')->constrained('platform_translation_keys')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('value');
            $table->timestamps();
            $table->unique(
                ['platform_language_id', 'platform_translation_key_id', 'version'],
                'platform_translation_value_unique'
            );
            $table->index(['platform_language_id', 'version'], 'platform_translation_version_idx');
        });

        DB::table('platform_languages')->insert([
            'code' => 'sr',
            'name' => 'Srpski',
            'is_enabled' => true,
            'is_active' => true,
            'current_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_translation_values');
        Schema::dropIfExists('platform_translation_imports');
        Schema::dropIfExists('platform_translation_keys');
        Schema::dropIfExists('platform_languages');
    }
};
