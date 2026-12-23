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
        // folder_roles is created with folder_id. This rename only applies to an older column name.
        if (! Schema::hasColumn('folder_roles', 'folder_name')) {
            return;
        }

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
