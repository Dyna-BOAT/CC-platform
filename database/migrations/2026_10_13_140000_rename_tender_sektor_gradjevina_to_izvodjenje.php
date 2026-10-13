<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $from = ['Gradjevina', 'Građevina', 'GRADJEVINA', 'Izvodjenje'];
        $to = 'Izvođenje';

        $opstiPravni = ['Opšti', 'Opsti', 'Pravni', 'Opsti i pravni', 'Opšti i Pravni'];
        $opstiPravniTo = 'Opšti i pravni';

        if (Schema::hasColumn('users', 'sektor')) {
            DB::table('users')->whereIn('sektor', $from)->update(['sektor' => $to]);
            DB::table('users')->whereIn('sektor', $opstiPravni)->update(['sektor' => $opstiPravniTo]);
        }
        if (Schema::hasColumn('tenders', 'sektor')) {
            DB::table('tenders')->whereIn('sektor', $from)->update(['sektor' => $to]);
            DB::table('tenders')->whereIn('sektor', $opstiPravni)->update(['sektor' => $opstiPravniTo]);
        }
        if (! Schema::hasColumn('tenders', 'sektori')) {
            return;
        }

        DB::table('tenders')
            ->whereNotNull('sektori')
            ->orderBy('id')
            ->select(['id', 'sektori'])
            ->chunkById(200, function ($rows) use ($from, $to, $opstiPravni, $opstiPravniTo) {
                foreach ($rows as $row) {
                    $list = json_decode((string) $row->sektori, true);
                    if (! is_array($list)) {
                        continue;
                    }
                    $changed = false;
                    $next = [];
                    foreach ($list as $item) {
                        $item = trim((string) $item);
                        if (in_array($item, $from, true)) {
                            $canon = $to;
                        } elseif (in_array($item, $opstiPravni, true)) {
                            $canon = $opstiPravniTo;
                        } else {
                            $canon = $item;
                        }
                        if ($canon !== $item) {
                            $changed = true;
                        }
                        if ($canon !== '') {
                            $next[] = $canon;
                        }
                    }
                    $next = array_values(array_unique($next));
                    if ($changed) {
                        DB::table('tenders')->where('id', $row->id)->update([
                            'sektori' => json_encode($next, JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'sektor')) {
            DB::table('users')->where('sektor', 'Izvođenje')->update(['sektor' => 'Gradjevina']);
        }
        if (Schema::hasColumn('tenders', 'sektor')) {
            DB::table('tenders')->where('sektor', 'Izvođenje')->update(['sektor' => 'Gradjevina']);
        }
        if (! Schema::hasColumn('tenders', 'sektori')) {
            return;
        }

        DB::table('tenders')
            ->whereNotNull('sektori')
            ->orderBy('id')
            ->select(['id', 'sektori'])
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $list = json_decode((string) $row->sektori, true);
                    if (! is_array($list)) {
                        continue;
                    }
                    $changed = false;
                    $next = [];
                    foreach ($list as $item) {
                        $item = (string) $item;
                        $canon = $item === 'Izvođenje' ? 'Gradjevina' : $item;
                        if ($canon !== $item) {
                            $changed = true;
                        }
                        $next[] = $canon;
                    }
                    if ($changed) {
                        DB::table('tenders')->where('id', $row->id)->update([
                            'sektori' => json_encode(array_values(array_unique($next)), JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            });
    }
};
