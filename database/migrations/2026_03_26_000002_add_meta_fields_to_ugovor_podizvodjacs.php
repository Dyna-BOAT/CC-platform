<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'valuta')) {
                $table->string('valuta', 10)->nullable()->after('vrednost');
            }
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'uslovi_placanja')) {
                $table->text('uslovi_placanja')->nullable()->after('valuta');
            }
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'avans_iznos')) {
                $table->decimal('avans_iznos', 18, 2)->nullable()->after('avans');
            }
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'pocetak')) {
                $table->date('pocetak')->nullable()->after('uslovi_placanja');
            }
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'kraj')) {
                $table->date('kraj')->nullable()->after('pocetak');
            }
            if (!Schema::hasColumn('ugovor_podizvodjacs', 'napomene')) {
                $table->text('napomene')->nullable()->after('kraj');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            $cols = ['napomene', 'kraj', 'pocetak', 'avans_iznos', 'uslovi_placanja', 'valuta'];
            foreach ($cols as $c) {
                if (Schema::hasColumn('ugovor_podizvodjacs', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};

