<?php

namespace App\Console\Commands;

use App\Jobs\FetchWebSourceJob;
use App\Models\AiWebSource;
use App\Services\AI\Web\WebSourceFetcher;
use App\Services\AI\Web\WebSourceIngestService;
use Illuminate\Console\Command;

class AiRefreshWebSourcesCommand extends Command
{
    protected $signature = 'ai:refresh-web-sources
                            {--sync : Indeksiraj odmah (bez queue)}
                            {--force : Ponovo indeksiraj čak i ako se sadržaj nije promenio}
                            {--id= : Samo jedan izvor po ID}
                            {--pause=2 : Pauza u sekundama između fetch-ova (samo --sync)}';

    protected $description = 'Preuzmi kurirane internet stranice sa whitelist domena i indeksiraj u Qdrant';

    public function handle(WebSourceIngestService $ingest, WebSourceFetcher $fetcher): int
    {
        $query = AiWebSource::query()->where('enabled', true);
        if ($this->option('id')) {
            $query->whereKey((int) $this->option('id'));
        }

        $sources = $query->orderBy('id')->get();
        if ($sources->isEmpty()) {
            $this->warn('Nema aktivnih web izvora.');

            return self::SUCCESS;
        }

        $sync = (bool) $this->option('sync');
        $force = (bool) $this->option('force');
        $pauseSeconds = max(0, (int) $this->option('pause'));
        $ok = 0;
        $skipped = 0;
        $fail = 0;
        $seenDomains = [];

        foreach ($sources as $index => $source) {
            if ($sync && $index > 0 && $pauseSeconds > 0) {
                sleep($pauseSeconds);
            }

            $host = $fetcher->extractHost($source->url);
            if ($sync && isset($seenDomains[$host])) {
                $domainCooldown = (int) config('ai.web_sources.rate_limit_domain_seconds', 30);
                $elapsed = time() - $seenDomains[$host];
                if ($domainCooldown > 0 && $elapsed < $domainCooldown) {
                    sleep($domainCooldown - $elapsed);
                }
            }

            $this->line('Fetch: '.$source->url);

            try {
                if ($sync) {
                    $result = $ingest->ingest($source, true, true, $force);
                    $seenDomains[$host] = time();

                    if ($result['skipped']) {
                        $skipped++;
                        $this->comment('  Preskočeno: '.$result['message']);
                    } else {
                        $ok++;
                        $this->info('  Indeksirano: '.$result['message']);
                    }
                } else {
                    FetchWebSourceJob::dispatch($source->id, false, true, $force);
                    $ok++;
                }
            } catch (\Throwable $e) {
                $fail++;
                $this->error('  '.$e->getMessage());
            }
        }

        if ($sync) {
            $this->info("Završeno: {$ok} indeksirano, {$skipped} preskočeno, {$fail} grešaka.");
        } else {
            $this->info("Završeno: {$ok} poslato u queue, {$fail} grešaka.");
        }

        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }
}
