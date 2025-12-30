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
        Schema::create('plan_ugovaranja_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_id')->constrained()->onDelete('cascade');
            $table->string('type'); // 'odobrena_ponuda' ili 'analiza'
            $table->string('filename');
            $table->string('google_file_id')->nullable(); // ako uploaduješ na GDrive
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
