<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
public function up()
{
    if (! Schema::hasColumn('project_folders', 'folder_name')) {
        Schema::table('project_folders', function (Blueprint $table) {
            $table->string('folder_name')->nullable();
        });
    }
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_folders', function (Blueprint $table) {
            //
        });
    }
};
