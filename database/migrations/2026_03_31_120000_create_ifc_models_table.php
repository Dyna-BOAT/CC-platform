<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ifc_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('original_name')->nullable();
            $table->string('storage_disk')->default('public');
            $table->string('path'); // e.g. ifc/{project_id}/v{version}/{uuid}.ifc
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['project_id', 'version']);
            $table->index(['project_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ifc_models');
    }
};

