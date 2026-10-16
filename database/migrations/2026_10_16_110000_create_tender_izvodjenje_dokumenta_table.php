<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_izvodjenje_dokumenta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('name');
            $table->string('file_id')->nullable();
            $table->boolean('za_izvodjenje')->default(false);
            $table->boolean('je_predmer')->default(false);
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tender_id', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_izvodjenje_dokumenta');
    }
};
