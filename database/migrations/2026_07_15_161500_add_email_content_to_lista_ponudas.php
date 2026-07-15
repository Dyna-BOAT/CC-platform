<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'email_subject')) {
                $table->string('email_subject', 500)->nullable()->after('email_error');
            }
            if (! Schema::hasColumn('lista_ponudas', 'email_body')) {
                $table->longText('email_body')->nullable()->after('email_subject');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'email_body')) {
                $table->dropColumn('email_body');
            }
            if (Schema::hasColumn('lista_ponudas', 'email_subject')) {
                $table->dropColumn('email_subject');
            }
        });
    }
};
