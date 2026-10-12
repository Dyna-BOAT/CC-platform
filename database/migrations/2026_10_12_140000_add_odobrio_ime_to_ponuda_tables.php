<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (! Schema::hasColumn('ponuda_dokuments', 'odobrio_ime')) {
                $table->string('odobrio_ime', 191)->nullable()->after('odobrio_user_id');
            }
        });

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'odobrio_ime')) {
                $table->string('odobrio_ime', 191)->nullable()->after('odobrio_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_ime')) {
                $table->dropColumn('odobrio_ime');
            }
        });

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'odobrio_ime')) {
                $table->dropColumn('odobrio_ime');
            }
        });
    }
};
