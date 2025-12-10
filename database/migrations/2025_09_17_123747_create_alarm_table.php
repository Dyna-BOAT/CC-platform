<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('alarms', function (Blueprint $table) {
            $table->id();
            $table->string('message');
            $table->string('color')->nullable();
            $table->string('type')->defeault('info');

            // Relacije
            $table->foreignId('project_folder_id')
                ->nullable()
                ->constrained('project_folders')
                ->onDelete('cascade');

            $table->foreignId('project_id')
                ->nullable()
                ->constrained('projects')
                ->onDelete('cascade');

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('cascade');

            $table->foreignId('role_id')
                ->nullable()
                ->constrained('roles')
                ->onDelete('cascade');

            // Kada je user video alarm
            $table->timestamp('seen_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alarms');
    }
};
