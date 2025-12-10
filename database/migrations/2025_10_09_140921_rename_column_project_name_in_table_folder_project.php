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
        Schema::table('folder_roles', function (Blueprint $table) {
            $table->renameColumn('folder_name', 'project_folder_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('folder_project', function (Blueprint $table) {
            $table->renameColumn('folder_name', 'project_folder_id');
        });
    }
};
