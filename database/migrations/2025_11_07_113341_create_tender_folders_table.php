<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tender_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')
                  ->constrained('tenders')
                  ->onDelete('cascade');
            $table->string('name'); // naziv foldera
            $table->string('path'); // putanja na Google Drive-u
            $table->string('google_folder_id')->nullable(); // ID foldera na Google Drive-u
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_folders');
    }
};
