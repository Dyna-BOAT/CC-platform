<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_investitors')) {
            Schema::table('ugovor_investitors', function (Blueprint $table) {
                if (! Schema::hasColumn('ugovor_investitors', 'retencija_dobro_izvrsenje_procenat')) {
                    $table->decimal('retencija_dobro_izvrsenje_procenat', 5, 2)->nullable()->after('garancija_dobro_izvrsenje_posla');
                }
                if (! Schema::hasColumn('ugovor_investitors', 'primopredaja_datum')) {
                    $table->date('primopredaja_datum')->nullable()->after('primopredaja');
                }
            });
        }

        if (Schema::hasTable('situacija_izlazna')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                if (! Schema::hasColumn('situacija_izlazna', 'obracun_json')) {
                    $table->json('obracun_json')->nullable()->after('vrednost');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('situacija_izlazna') && Schema::hasColumn('situacija_izlazna', 'obracun_json')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                $table->dropColumn('obracun_json');
            });
        }

        if (Schema::hasTable('ugovor_investitors')) {
            Schema::table('ugovor_investitors', function (Blueprint $table) {
                if (Schema::hasColumn('ugovor_investitors', 'primopredaja_datum')) {
                    $table->dropColumn('primopredaja_datum');
                }
                if (Schema::hasColumn('ugovor_investitors', 'retencija_dobro_izvrsenje_procenat')) {
                    $table->dropColumn('retencija_dobro_izvrsenje_procenat');
                }
            });
        }
    }
};
