<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }

        if (! Schema::hasTable('ugovor_gk_kolicina_realizacijas')) {
            Schema::create('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ugovor_gk_kolicina_id')
                    ->constrained('ugovor_gk_kolicinas')
                    ->cascadeOnDelete();
                $table->string('mesec', 7);
                $table->unsignedBigInteger('situacija_ulazna_id')->nullable();
                $table->decimal('kolicina', 18, 4);
                $table->timestamps();

                $table->unique(['ugovor_gk_kolicina_id', 'mesec'], 'ugk_real_gk_mesec_unique');
                $table->index(['mesec'], 'ugk_real_mesec_idx');
            });

            return;
        }

        if (! Schema::hasColumn('ugovor_gk_kolicina_realizacijas', 'mesec')) {
            Schema::table('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
                $table->string('mesec', 7)->nullable();
            });
        }

        if (Schema::hasColumn('ugovor_gk_kolicina_realizacijas', 'situacija_ulazna_id')) {
            try {
                Schema::table('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
                    $table->dropUnique('ugk_real_gk_sit_unique');
                });
            } catch (\Throwable $e) {
                // unique may already be gone
            }

            try {
                DB::statement('ALTER TABLE ugovor_gk_kolicina_realizacijas MODIFY situacija_ulazna_id BIGINT UNSIGNED NULL');
            } catch (\Throwable $e) {
                // already nullable
            }

            if (DB::getDriverName() === 'sqlite') {
                $query = DB::table('ugovor_gk_kolicina_realizacijas as r')
                    ->where(function ($q) {
                        $q->whereNull('r.mesec')->orWhere('r.mesec', '');
                    });
                if (Schema::hasTable('situacija_ulazna')) {
                    $query->leftJoin('situacija_ulazna as s', 's.id', '=', 'r.situacija_ulazna_id')
                        ->select('r.id', 's.datum', 's.datum_izdavanja', 'r.created_at');
                } else {
                    $query->select('r.id', 'r.created_at');
                }
                foreach ($query->get() as $row) {
                    $source = $row->datum ?? $row->datum_izdavanja ?? $row->created_at ?? null;
                    $mesec = $source ? substr((string) $source, 0, 7) : null;
                    if ($mesec) {
                        DB::table('ugovor_gk_kolicina_realizacijas')->where('id', $row->id)->update(['mesec' => $mesec]);
                    }
                }
            } elseif (Schema::hasTable('situacija_ulazna')) {
                DB::statement("
                    UPDATE ugovor_gk_kolicina_realizacijas r
                    LEFT JOIN situacija_ulazna s ON s.id = r.situacija_ulazna_id
                    SET r.mesec = DATE_FORMAT(COALESCE(s.datum, s.datum_izdavanja, r.created_at), '%Y-%m')
                    WHERE r.mesec IS NULL OR r.mesec = ''
                ");
            } else {
                DB::statement("
                    UPDATE ugovor_gk_kolicina_realizacijas
                    SET mesec = DATE_FORMAT(created_at, '%Y-%m')
                    WHERE mesec IS NULL OR mesec = ''
                ");
            }
        }

        $dupes = DB::table('ugovor_gk_kolicina_realizacijas')
            ->whereNotNull('mesec')
            ->where('mesec', '!=', '')
            ->select('ugovor_gk_kolicina_id', 'mesec', DB::raw('MIN(id) as keep_id'), DB::raw('SUM(kolicina) as qty'))
            ->groupBy('ugovor_gk_kolicina_id', 'mesec')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        foreach ($dupes as $dupe) {
            DB::table('ugovor_gk_kolicina_realizacijas')
                ->where('ugovor_gk_kolicina_id', $dupe->ugovor_gk_kolicina_id)
                ->where('mesec', $dupe->mesec)
                ->where('id', '!=', $dupe->keep_id)
                ->delete();
            DB::table('ugovor_gk_kolicina_realizacijas')
                ->where('id', $dupe->keep_id)
                ->update(['kolicina' => $dupe->qty]);
        }

        try {
            Schema::table('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
                $table->unique(['ugovor_gk_kolicina_id', 'mesec'], 'ugk_real_gk_mesec_unique');
            });
        } catch (\Throwable $e) {
            // unique already exists
        }
    }

    public function down(): void
    {
        // Keep table; month-keyed rows are the current contract.
    }
};
