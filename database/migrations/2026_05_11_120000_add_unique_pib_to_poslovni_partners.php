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

        // 2) Trim i normalizuj placeholdere ("", "-", "/", "n/a", "N/A", samo whitespace)
        //    u NULL da MySQL ne tretira te „prazne" vrednosti kao duplikate.
        DB::statement("UPDATE poslovni_partners SET pib = TRIM(pib) WHERE pib IS NOT NULL");
        DB::table('poslovni_partners')
            ->whereNotNull('pib')
            ->where(function ($q) {
                $q->where('pib', '')
                    ->orWhere('pib', '-')
                    ->orWhere('pib', '/')
                    ->orWhere('pib', 'n/a')
                    ->orWhere('pib', 'N/A')
                    ->orWhereRaw('pib REGEXP "^[[:space:]]*$"');
            })
            ->update(['pib' => null]);

        // 3) Detektuj prave duplikate i ako ih ima — javi tačne ID-eve i nazive,
        //    pa zaustavi migraciju (korisnik mora ručno da reši šta zadržava).
        $duplicatePibs = DB::table('poslovni_partners')
            ->select('pib', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('pib')
            ->groupBy('pib')
            ->having('cnt', '>', 1)
            ->pluck('pib')
            ->all();

        if (!empty($duplicatePibs)) {
            $rows = DB::table('poslovni_partners')
                ->whereIn('pib', $duplicatePibs)
                ->orderBy('pib')
                ->orderBy('id')
                ->get(['id', 'naziv', 'pib']);

            $grouped = $rows->groupBy('pib')->map(function ($items, $pib) {
                $list = $items->map(fn ($r) => "    - id={$r->id}, naziv=\"{$r->naziv}\"")->implode("\n");
                return "  PIB {$pib}:\n{$list}";
            })->implode("\n");

            throw new \RuntimeException(
                "Ne mogu da dodam UNIQUE indeks na poslovni_partners.pib jer postoje duplikati.\n"
                . "Za svaku grupu zadrži samo jedan zapis sa tačnim PIB-om, a kod ostalih PIB obriši "
                . "(ili spoji partnere). Lista duplikata:\n" . $grouped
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
