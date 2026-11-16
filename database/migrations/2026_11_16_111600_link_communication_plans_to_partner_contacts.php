<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('communication_plans')) {
            return;
        }

        Schema::table('communication_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('communication_plans', 'poslovni_partner_id')) {
                $table->unsignedBigInteger('poslovni_partner_id')->nullable();
                $table->foreign('poslovni_partner_id')->references('id')->on('poslovni_partners')->nullOnDelete();
            }
            if (! Schema::hasColumn('communication_plans', 'kontakt_osoba_id')) {
                $table->unsignedBigInteger('kontakt_osoba_id')->nullable();
                $table->foreign('kontakt_osoba_id')->references('id')->on('kontakt_osobas')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('communication_plans')) {
            return;
        }

        Schema::table('communication_plans', function (Blueprint $table) {
            if (Schema::hasColumn('communication_plans', 'kontakt_osoba_id')) {
                $table->dropForeign(['kontakt_osoba_id']);
                $table->dropColumn('kontakt_osoba_id');
            }
            if (Schema::hasColumn('communication_plans', 'poslovni_partner_id')) {
                $table->dropForeign(['poslovni_partner_id']);
                $table->dropColumn('poslovni_partner_id');
            }
        });
    }
};
