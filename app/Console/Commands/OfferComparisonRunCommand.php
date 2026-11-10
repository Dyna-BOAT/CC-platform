<?php

namespace App\Console\Commands;

use App\Jobs\RunOfferComparisonJob;
use App\Models\OfferComparison;
use App\Services\OfferComparison\OfferComparisonRunner;
use Illuminate\Console\Command;

/**
 * Pokreće obradu analize u CLI procesu (van HTTP/php-fpm) — pouzdano za velike Excelle.
 */
class OfferComparisonRunCommand extends Command
{
    protected $signature = 'offer-comparison:run
                            {comparison : ID poređenja}
                            {--force : Pokreni i ako već ima aktivan PID}';

    protected $description = 'Obradi predmer/ponude za OfferComparison u pozadini';

    public function handle(OfferComparisonRunner $runner): int
    {
        // Jedan dokument po jedan + blob flush; -1 ako host dozvoli (inače 3G).
        @ini_set('memory_limit', '-1');
        if ((string) ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '3072M');
        }
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $id = (int) $this->argument('comparison');
        $comparison = OfferComparison::query()->find($id);
        if (! $comparison) {
            $this->error('Poređenje #'.$id.' ne postoji.');

            return self::FAILURE;
        }

        $this->info('Start obrade #'.$id.' (status='.$comparison->status.', memory_limit='.ini_get('memory_limit').')');
        $runner->reportProgress($comparison, [
            'done' => 0,
            'total' => max(1, count((array) ($comparison->meta['predmer_file_names'] ?? [])), count((array) ($comparison->meta['predmer_drive_docs'] ?? []))),
            'phase' => 'start',
            'current' => null,
            'message' => 'CLI obrada pokrenuta…',
        ]);

        (new RunOfferComparisonJob($id, []))->handle($runner);

        $comparison->refresh();
        $this->info('Kraj #'.$id.' → '.$comparison->status);

        return $comparison->status === 'ready' ? self::SUCCESS : self::FAILURE;
    }
}
