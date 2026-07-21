<?php

namespace App\Console\Commands;

use App\Services\Ponude\PartnerEmailUpitStatsService;
use Illuminate\Console\Command;

class PartnersBackfillEmailUpitStatsCommand extends Command
{
    protected $signature = 'partners:backfill-email-upit-stats
                            {--fresh : Obriši postojeću statistiku pre ponovnog učitavanja iz liste upita}';

    protected $description = 'Popuni statistiku poslatih upita po email adresi iz sačuvanih email_recipients redova.';

    public function handle(PartnerEmailUpitStatsService $stats): int
    {
        $fresh = (bool) $this->option('fresh');
        if ($fresh && ! $this->confirm('Obrisati postojeću statistiku i učitati je ponovo?', true)) {
            return self::FAILURE;
        }

        $recorded = $stats->backfillFromListaPonudas($fresh);

        $this->info("Obrađeno slanja partnera: {$recorded}");

        return self::SUCCESS;
    }
}
