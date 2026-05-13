<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PartnersMerge extends Command
{
    protected $signature = 'partners:merge
        {--keep= : ID partnera koji se ZADRŽAVA}
        {--from= : ID-evi partnera koji se spajaju u keep (zarezom razdvojeno, npr. 42,57)}
        {--dry-run : Samo prikaži šta bi se desilo, bez upisa}
        {--force : Preskoči potvrdu}';

    protected $description = 'Spaja duplikate poslovnih partnera: prebacuje sve reference iz --from u --keep, pa briše --from partnere.';

    public function handle(): int
    {
        $keep = (int) $this->option('keep');
        $from = collect(explode(',', (string) $this->option('from')))
            ->map(fn ($v) => (int) trim($v))
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();

        if ($keep <= 0 || empty($from)) {
            $this->error('Moraš proslediti --keep=<id> i --from=<id1,id2,...>');
            return self::INVALID;
        }
        if (in_array($keep, $from, true)) {
            $this->error("Vrednost --keep ({$keep}) ne sme da bude i u --from.");
            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');

        $keepPartner = DB::table('poslovni_partners')->where('id', $keep)->first();
        if (!$keepPartner) {
            $this->error("Partner id={$keep} ne postoji.");
            return self::FAILURE;
        }
        $fromPartners = DB::table('poslovni_partners')->whereIn('id', $from)->get();
        if ($fromPartners->count() !== count($from)) {
            $foundIds = $fromPartners->pluck('id')->all();
            $missing = array_values(array_diff($from, $foundIds));
            $this->error('Nepostojeći --from id(s): ' . implode(', ', $missing));
            return self::FAILURE;
        }

        $this->info("ZADRŽAVA SE: id={$keepPartner->id}, naziv=\"{$keepPartner->naziv}\", PIB=" . ($keepPartner->pib ?? '—'));
        $this->warn('SPAJA SE U KEEP (biće obrisani):');
        $this->table(['id', 'naziv', 'pib', 'created_at'], $fromPartners->map(fn ($p) => [
            $p->id,
            $p->naziv,
            $p->pib ?? '—',
            $p->created_at,
        ])->all());

        if (!$dryRun && !$this->option('force')) {
            if (!$this->confirm('Da nastavim sa spajanjem?', false)) {
                $this->line('Otkazano.');
                return self::SUCCESS;
            }
        }

        $tables = PartnersDuplicates::REFERENCES;

        DB::beginTransaction();
        try {
            $movedTotal = 0;
            $deletedConflicts = 0;

            foreach ($tables as [$table, $column]) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                    continue;
                }

                $beforeMove = (int) DB::table($table)->whereIn($column, $from)->count();
                if ($beforeMove === 0) {
                    continue;
                }

                // Posebno tretiraj tabele sa unique constraint-om na (drugi_ID, partner_id),
                // da ne pukne kada keep partner već ima isti zapis.
                if ($table === 'lista_ponuda_poslovni_partner') {
                    // Obriši iz `from` one redove koji bi pravili konflikt sa već postojećim u keep-u.
                    $deletedConflicts += (int) DB::table($table)
                        ->whereIn($column, $from)
                        ->whereIn('lista_ponuda_id', function ($q) use ($column, $keep) {
                            $q->select('lista_ponuda_id')
                                ->from('lista_ponuda_poslovni_partner')
                                ->where($column, $keep);
                        })
                        ->delete();
                } elseif ($table === 'partner_ratings' && Schema::hasColumn($table, 'user_id')) {
                    $deletedConflicts += (int) DB::table($table)
                        ->whereIn($column, $from)
                        ->whereIn('user_id', function ($q) use ($column, $keep) {
                            $q->select('user_id')
                                ->from('partner_ratings')
                                ->where($column, $keep);
                        })
                        ->delete();
                } elseif ($table === 'partner_kategorije_radova' && Schema::hasColumn($table, 'grupa_radova_id')) {
                    // Ako postoji par (keep, grupa) već, obrisi konflikt iz from.
                    $deletedConflicts += (int) DB::table($table)
                        ->whereIn($column, $from)
                        ->whereIn('grupa_radova_id', function ($q) use ($column, $keep) {
                            $q->select('grupa_radova_id')
                                ->from('partner_kategorije_radova')
                                ->where($column, $keep);
                        })
                        ->delete();
                }

                $remaining = (int) DB::table($table)->whereIn($column, $from)->count();
                $moved = 0;
                if ($remaining > 0) {
                    if ($dryRun) {
                        $moved = $remaining;
                    } else {
                        $moved = (int) DB::table($table)
                            ->whereIn($column, $from)
                            ->update([$column => $keep]);
                    }
                }
                $movedTotal += $moved;

                $this->line(sprintf(
                    '  %s.%s : prebačeno=%d, obrisani konflikti=%d',
                    $table, $column, $moved,
                    // konflikti su već obrisani za ovaj table ako je grana iznad pogodila
                    ($beforeMove - $remaining)
                ));
            }

            if ($dryRun) {
                $this->info("DRY RUN: ukupno bi se prebacilo {$movedTotal} referenci. Partneri " . implode(',', $from) . " bi bili obrisani.");
                DB::rollBack();
                return self::SUCCESS;
            }

            $deletedPartners = (int) DB::table('poslovni_partners')->whereIn('id', $from)->delete();
            DB::commit();

            $this->info("Gotovo. Premešteno referenci: {$movedTotal}. Obrisanih partnera: {$deletedPartners}.");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Greška: ' . $e->getMessage());
            $this->line('Sve izmene su poništene (transakcija). Stack:');
            $this->line($e->getTraceAsString());
            return self::FAILURE;
        }
    }
}
