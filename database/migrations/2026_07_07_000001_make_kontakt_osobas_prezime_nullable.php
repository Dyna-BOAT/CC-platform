<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kontakt_osobas')) {
            return;
        }

        if (Schema::hasColumn('kontakt_osobas', 'prezime')) {
            $rows = DB::table('kontakt_osobas')
                ->select(['id', 'ime', 'prezime'])
                ->whereNotNull('prezime')
                ->where('prezime', '!=', '')
                ->get();

            foreach ($rows as $row) {
                $ime = trim((string) ($row->ime ?? ''));
                $prezime = trim((string) ($row->prezime ?? ''));
                if ($prezime === '') {
                    continue;
                }

                $merged = $ime;
                if ($ime === '') {
                    $merged = $prezime;
                } elseif (! str_contains(mb_strtolower($ime), mb_strtolower($prezime))) {
                    $merged = trim($ime . ' ' . $prezime);
                }

                DB::table('kontakt_osobas')->where('id', $row->id)->update([
                    'ime' => $merged,
                    'prezime' => null,
                ]);
            }

            Schema::table('kontakt_osobas', function (Blueprint $table) {
                $table->string('prezime')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('kontakt_osobas') || ! Schema::hasColumn('kontakt_osobas', 'prezime')) {
            return;
        }

        Schema::table('kontakt_osobas', function (Blueprint $table) {
            $table->string('prezime')->nullable(false)->change();
        });
    }
};
