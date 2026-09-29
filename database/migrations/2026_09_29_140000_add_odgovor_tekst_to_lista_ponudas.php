<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'odgovor_tekst')) {
                $table->longText('odgovor_tekst')->nullable()->after('email_body');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'odgovor_tekst')) {
                $table->dropColumn('odgovor_tekst');
            }
        });
    }
};
