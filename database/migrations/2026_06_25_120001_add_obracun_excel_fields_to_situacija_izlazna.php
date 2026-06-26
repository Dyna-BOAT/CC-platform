<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (! Schema::hasColumn('situacija_izlazna', 'vrednost_izvor')) {
                $table->string('vrednost_izvor', 20)->nullable()->after('vrednost');
            }
            if (! Schema::hasColumn('situacija_izlazna', 'obracun_excel_drive_path')) {
                $table->string('obracun_excel_drive_path', 500)->nullable()->after('obracun_json');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (Schema::hasColumn('situacija_izlazna', 'obracun_excel_drive_path')) {
                $table->dropColumn('obracun_excel_drive_path');
            }
            if (Schema::hasColumn('situacija_izlazna', 'vrednost_izvor')) {
                $table->dropColumn('vrednost_izvor');
            }
        });
    }
};
