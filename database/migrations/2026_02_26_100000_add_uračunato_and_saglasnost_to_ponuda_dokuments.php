<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->boolean('uracunato_u_izlaznu_ponudu')->default(false)->after('approved');
            $table->string('saglasnost_google_file_id')->nullable()->after('uracunato_u_izlaznu_ponudu');
            $table->string('saglasnost_filename')->nullable()->after('saglasnost_google_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->dropColumn(['uracunato_u_izlaznu_ponudu', 'saglasnost_google_file_id', 'saglasnost_filename']);
        });
    }
};
