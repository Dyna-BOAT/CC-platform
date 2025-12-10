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
        Schema::create('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('user_id');
            $table->string('aktivnost');
            $table->date('planirani_pocetak')->nullable();
            $table->date('planirani_kraj')->nullable();
            $table->date('realni_pocetak')->nullable();
            $table->date('realni_kraj')->nullable();
            $table->string('status_aktivnosti')->nullable();
            $table->text('napomene')->nullable();
            $table->string('vrednost_radova')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dinamika_izvodjenjas');
    }
};
