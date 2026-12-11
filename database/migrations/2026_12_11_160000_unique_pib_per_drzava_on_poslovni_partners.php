<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropIndexIfPresent('poslovni_partners_pib_unique');

        $duplicates = DB::table('poslovni_partners')
            ->select('pib', 'drzava')
            ->whereNotNull('pib')
            ->where('pib', '!=', '')
            ->groupBy('pib', 'drzava')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            Log::warning('[poslovni_partners pib+drzava UNIQUE] Preskačem indeks, postoje duplikati istog broja u istoj državi.');

            return;
        }

        if ($this->indexExists('poslovni_partners_pib_drzava_unique')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->unique(['pib', 'drzava'], 'poslovni_partners_pib_drzava_unique');
        });
    }

    public function down(): void
    {
        $this->dropIndexIfPresent('poslovni_partners_pib_drzava_unique');
    }

    private function indexExists(string $name): bool
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'mysql') {
            return $connection->select('SHOW INDEX FROM poslovni_partners WHERE Key_name = ?', [$name]) !== [];
        }

        return $connection->select(
            "SELECT name FROM sqlite_master WHERE type = 'index' AND name = ?",
            [$name]
        ) !== [];
    }

    private function dropIndexIfPresent(string $name): void
    {
        if (! $this->indexExists($name)) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) use ($name) {
            $table->dropUnique($name);
        });
    }
};
