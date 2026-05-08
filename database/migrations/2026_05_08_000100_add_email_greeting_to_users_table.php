<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // "S postovanjem," ili slicno - ide na pocetku potpisa, iznad logo-a
            $table->string('email_greeting', 255)->nullable()->after('email_signature');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_greeting');
        });
    }
};
