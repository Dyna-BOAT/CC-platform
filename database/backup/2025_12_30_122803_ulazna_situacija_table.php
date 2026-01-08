<?php 
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('situacija_ulazna', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->text('opis')->nullable();
            $table->string('bar')->nullable(); // dodato polje bar
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete(); // dodato project_id
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupe_radova')->nullOnDelete();
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrste_radova')->nullOnDelete();
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicije_radova')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('situacija_ulazna');
    }
};
