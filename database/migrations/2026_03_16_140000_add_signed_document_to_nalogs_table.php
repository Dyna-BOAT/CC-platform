<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nalogs', function (Blueprint $table) {
            $table->string('signed_filename')->nullable();
            $table->string('signed_google_file_id')->nullable();
            $table->timestamp('signed_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('nalogs', function (Blueprint $table) {
            $table->dropColumn(['signed_filename', 'signed_google_file_id', 'signed_uploaded_at']);
        });
    }
};

