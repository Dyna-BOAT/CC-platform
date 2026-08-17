<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->string('odbijena_google_file_id')->nullable()->after('revizija_filename');
            $table->string('odbijena_filename')->nullable()->after('odbijena_google_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->dropColumn(['odbijena_google_file_id', 'odbijena_filename']);
        });
    }
};
