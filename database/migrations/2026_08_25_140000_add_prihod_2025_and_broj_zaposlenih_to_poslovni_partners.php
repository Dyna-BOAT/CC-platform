<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('poslovni_partners', 'prihod_2025')) {
                $table->decimal('prihod_2025', 15, 2)->nullable()->after('partner_status_komentar');
            }
            if (! Schema::hasColumn('poslovni_partners', 'broj_zaposlenih')) {
                $table->unsignedInteger('broj_zaposlenih')->nullable()->after('prihod_2025');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('poslovni_partners', 'broj_zaposlenih')) {
                $cols[] = 'broj_zaposlenih';
            }
            if (Schema::hasColumn('poslovni_partners', 'prihod_2025')) {
                $cols[] = 'prihod_2025';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
