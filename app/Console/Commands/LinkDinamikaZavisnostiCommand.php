<?php

namespace App\Console\Commands;

use App\Models\DinamikaIzvodjenja;
use App\Services\Dinamika\DinamikaZavisnostLinker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class LinkDinamikaZavisnostiCommand extends Command
{
    protected $signature = 'dinamika:link-zavisnosti
                            {--project= : ID projekta (svi projekti ako nije dato)}
                            {--verzija= : Broj verzije (sve verzije ako nije dato)}';

    protected $description = 'Poveži prethodnike/naslednike dinamike (MS Project ID) u graf zavisnosti';

    public function handle(DinamikaZavisnostLinker $linker): int
    {
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')
            || ! Schema::hasTable('dinamika_zavisnosti')
        ) {
            $this->error('Nedostaje migracija msp_id / dinamika_zavisnosti. Pokreni: php artisan migrate');

            return self::FAILURE;
        }

        $projectId = $this->option('project') !== null && $this->option('project') !== ''
            ? (int) $this->option('project')
            : null;
        $verzija = $this->option('verzija') !== null && $this->option('verzija') !== ''
            ? (int) $this->option('verzija')
            : null;

        $query = DinamikaIzvodjenja::query()
            ->select('project_id', 'verzija_br')
            ->distinct()
            ->orderBy('project_id')
            ->orderBy('verzija_br');

        if ($projectId) {
            $query->where('project_id', $projectId);
        }
        if ($verzija) {
            $query->where('verzija_br', $verzija);
        }

        $pairs = $query->get();
        if ($pairs->isEmpty()) {
            $this->warn('Nema stavki dinamike za povezivanje.');

            return self::SUCCESS;
        }

        $totalLinked = 0;
        $totalUnresolved = 0;
        foreach ($pairs as $pair) {
            $result = $linker->rebuildForVersion((int) $pair->project_id, (int) $pair->verzija_br);
            $totalLinked += (int) $result['linked'];
            $totalUnresolved += (int) $result['unresolved'];
            $this->line(sprintf(
                'Projekat %d / v%d: %d veza, %d nerešenih, %d dodeljenih msp_id',
                (int) $pair->project_id,
                (int) $pair->verzija_br,
                (int) $result['linked'],
                (int) $result['unresolved'],
                (int) $result['assigned_msp']
            ));
        }

        $this->info("Ukupno: {$totalLinked} veza, {$totalUnresolved} nerešenih ID-jeva.");

        return self::SUCCESS;
    }
}
