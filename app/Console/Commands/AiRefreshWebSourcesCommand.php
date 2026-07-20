<?php

namespace App\Console\Commands;

use App\Jobs\FetchWebSourceJob;
use App\Models\AiWebSource;
use Illuminate\Console\Command;

class AiRefreshWebSourcesCommand extends Command
{
    protected $signature = 'ai:refresh-web-sources {--sync : Indeksiraj odmah (bez queue)} {--id= : Samo jedan izvor po ID}';

    protected $description = 'Preuzmi kurirane internet stranice sa whitelist domena i indeksiraj u Qdrant';

    public function handle(): int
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
        $ok = 0;
        $fail = 0;

        foreach ($sources as $source) {
            $this->line('Fetch: '.$source->url);
            try {
                if ($sync) {
                    FetchWebSourceJob::dispatchSync($source->id, true);
                } else {
                    FetchWebSourceJob::dispatch($source->id, false);
                }
                $ok++;
            } catch (\Throwable $e) {
                $fail++;
                $this->error('  '.$e->getMessage());
            }
        }

        $this->info("Završeno: {$ok} poslato, {$fail} grešaka.");

        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }
}
