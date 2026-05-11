<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1) PIB mora biti NULLABLE da bi praznine stale van unique provere.
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->string('pib')->nullable()->change();
        });

        // 2) Prazne stringove pretvori u NULL (da MySQL ne tretira "" kao duplikate).
        DB::table('poslovni_partners')->where('pib', '')->update(['pib' => null]);

        // 3) Detektuj eventualne duplikate i jasno prekini ako ih ima
        //    (korisnik treba da ih ručno reši pre nego što ide unique constraint).
        $duplicates = DB::table('poslovni_partners')
            ->select('pib', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('pib')
            ->groupBy('pib')
            ->having('cnt', '>', 1)
            ->pluck('pib')
            ->all();

        if (!empty($duplicates)) {
            throw new \RuntimeException(
                'Ne mogu da dodam UNIQUE indeks na poslovni_partners.pib jer postoje duplikati: '
                . implode(', ', $duplicates)
                . '. Obriši ili ispravi duplikate, pa pokreni migraciju ponovo.'
            );
        }

        // 4) Dodaj unique indeks.
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->unique('pib', 'poslovni_partners_pib_unique');
        });
    }

    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropUnique('poslovni_partners_pib_unique');
        });
    }
};
