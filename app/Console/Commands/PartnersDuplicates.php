<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PartnersDuplicates extends Command
{
    protected $signature = 'partners:duplicates {--pib= : Pretraži samo navedeni PIB (može biti i lista odvojena zarezom)}';

    protected $description = 'Prikazuje duplikate u poslovni_partners po PIB-u sa brojem referenci po svakom kandidatu (da znaš koga da zadržiš).';

    /**
     * Spisak (tabela, kolona) koji referenciraju poslovni_partners.id.
     */
    public const REFERENCES = [
        ['plan_nabavkas', 'poslovni_partner_id'],
        ['plan_nabavka_offers', 'poslovni_partner_id'],
        ['plan_nabavka_payments', 'poslovni_partner_id'],
        ['plan_nabavka_orders', 'poslovni_partner_id'],
        ['plan_nabavka_collections', 'poslovni_partner_id'],
        ['plan_ugovaranjas', 'poslovni_partner_id'],
        ['ugovor_podizvodjacs', 'poslovni_partner_id'],
        ['ugovor_investitors', 'poslovni_partner_id'],
        ['anex_ugovor_investitors', 'poslovni_partner_id'],
        ['lista_ponudas', 'poslovni_partner_id'],
        ['lista_ponuda_poslovni_partner', 'poslovni_partner_id'],
        ['ponuda_dokuments', 'poslovni_partner_id'],
        ['situacija_izlazna', 'investitor_id'],
        ['situacija_ulazna', 'kooperant_id'],
        ['kontakt_osobas', 'partner_id'],
        ['partner_kategorije_radova', 'partner_id'],
        ['partner_ratings', 'partner_id'],
        ['subcontractors_lists', 'partner_id'],
    ];

    public function handle(): int
    {
        $pibFilter = $this->option('pib');
        $pibFilter = $pibFilter ? array_filter(array_map('trim', explode(',', (string) $pibFilter))) : [];

        $dupQuery = DB::table('poslovni_partners')
            ->select('pib', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('pib')
            ->where('pib', '!=', '')
            ->groupBy('pib')
            ->having('cnt', '>', 1)
            ->orderBy('pib');

        if (!empty($pibFilter)) {
            $dupQuery->whereIn('pib', $pibFilter);
        }

        $duplicates = $dupQuery->pluck('pib')->all();

        if (empty($duplicates)) {
            $this->info('Nema duplikata PIB-a.');
            return self::SUCCESS;
        }

        foreach ($duplicates as $pib) {
            $partners = DB::table('poslovni_partners')
                ->where('pib', $pib)
                ->orderBy('id')
                ->get(['id', 'naziv', 'tip', 'created_at']);

            $this->line('');
            $this->info("PIB: {$pib}  (kandidati: " . $partners->count() . ')');

            $rows = [];
            foreach ($partners as $p) {
                $refs = $this->countRefs((int) $p->id);
                $rows[] = [
                    'id'       => $p->id,
                    'naziv'    => $p->naziv,
                    'tip'      => $p->tip,
                    'created'  => $p->created_at,
                    'ref_total' => $refs['total'],
                    'detail'   => $refs['detail'],
                ];
            }

            $this->table(
                ['id', 'naziv', 'tip', 'created_at', 'ukupno ref.', 'po tabelama'],
                array_map(fn ($r) => [$r['id'], $r['naziv'], $r['tip'], $r['created'], $r['ref_total'], $r['detail']], $rows)
            );

            $best = collect($rows)->sortByDesc('ref_total')->first();
            if ($best) {
                $others = collect($rows)
                    ->filter(fn ($r) => $r['id'] !== $best['id'])
                    ->pluck('id')
                    ->implode(',');
                $this->comment(
                    "Predlog: zadrži id={$best['id']} (\"{$best['naziv']}\"), spoji ostale.\n"
                    . "   php artisan partners:merge --keep={$best['id']} --from={$others}"
                );
            }
        }

        return self::SUCCESS;
    }

    private function countRefs(int $partnerId): array
    {
        $total = 0;
        $parts = [];
        foreach (self::REFERENCES as [$table, $column]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }
            $cnt = (int) DB::table($table)->where($column, $partnerId)->count();
            if ($cnt > 0) {
                $total += $cnt;
                $parts[] = "{$table}={$cnt}";
            }
        }
        return ['total' => $total, 'detail' => $parts ? implode(', ', $parts) : '—'];
    }
}
