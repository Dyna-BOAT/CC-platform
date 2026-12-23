<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_licna_kartas')) {
            return;
        }

        Schema::table('project_licna_kartas', function (Blueprint $table) {
            if (! Schema::hasColumn('project_licna_kartas', 'ud_ugovor_broj')) {
                $table->string('ud_ugovor_broj', 500)->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_datum_potpisivanja')) {
                $table->date('ud_datum_potpisivanja')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_predmet_ugovora')) {
                $table->text('ud_predmet_ugovora')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_tip_ugovora')) {
                $table->string('ud_tip_ugovora', 500)->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_ukupna_vrednost')) {
                $table->text('ud_ukupna_vrednost')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_avans')) {
                $table->text('ud_avans')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_rok')) {
                $table->text('ud_rok')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_garantni_period')) {
                $table->text('ud_garantni_period')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_ugovorne_kazne')) {
                $table->text('ud_ugovorne_kazne')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_garancija_za_avans')) {
                $table->text('ud_garancija_za_avans')->nullable();
            }
            if (! Schema::hasColumn('project_licna_kartas', 'ud_garancije')) {
                $table->json('ud_garancije')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('project_licna_kartas')) {
            return;
        }

        Schema::table('project_licna_kartas', function (Blueprint $table) {
            $table->dropColumn([
                'ud_ugovor_broj',
                'ud_datum_potpisivanja',
                'ud_predmet_ugovora',
                'ud_tip_ugovora',
                'ud_ukupna_vrednost',
                'ud_avans',
                'ud_rok',
                'ud_garantni_period',
                'ud_ugovorne_kazne',
                'ud_garancija_za_avans',
                'ud_garancije',
            ]);
        });
    }
};
