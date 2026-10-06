<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_photo_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('user_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->constrained('user_photo_albums')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('google_media_id', 191);
            $table->string('filename')->nullable();
            $table->string('mime', 120)->nullable();
            $table->string('disk_path');
            $table->timestamp('picked_at')->nullable();
            $table->timestamps();

            $table->unique(['album_id', 'google_media_id'], 'user_photos_album_media');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_photos');
        Schema::dropIfExists('user_photo_albums');
    }
};
