<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('google_file_id');
            $table->string('google_folder_file_id');
            $table->string('mime_type');  
            $table->string('project_fodler_id');
            $table->unsignedBigInteger('structure_folder_id')->nullable();
            $table->timestamps();

            $table->foreign('structure_folder_id')->references('id')->on('structure_folders')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
