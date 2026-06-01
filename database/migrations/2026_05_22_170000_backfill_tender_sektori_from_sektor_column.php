<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('tenders', 'sektor')) {
            return;
        }

        $hasSektori = Schema::hasColumn('tenders', 'sektori');

        DB::table('tenders')
            ->whereNotNull('sektor')
            ->where('sektor', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($hasSektori) {
                foreach ($rows as $row) {
                    $sektor = trim((string) $row->sektor);
                    if ($sektor === '') {
                        continue;
                    }

                    $update = ['sektor' => $sektor];
                    if ($hasSektori) {
                        $existing = $row->sektori ?? null;
                        $needsJson = $existing === null
                            || $existing === ''
                            || $existing === '[]'
                            || $existing === 'null';
                        if ($needsJson) {
                            $update['sektori'] = json_encode([$sektor], JSON_UNESCAPED_UNICODE);
                        }
                    }

                    DB::table('tenders')->where('id', $row->id)->update($update);
                }
            });
    }

    public function down(): void
    {
        // Podaci ostaju — backfill je idempotentan.
    }
};
