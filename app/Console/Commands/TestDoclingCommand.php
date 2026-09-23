<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TestDoclingCommand extends Command
{
    protected $signature = 'docling:test';

    protected $description = 'Provera konekcije Laravel → Docling Serve (čitanje PDF ponuda za glas)';

    public function handle(): int
    {
        $enabled = (bool) config('ai.docling.enabled', false);
        $baseUrl = rtrim((string) config('ai.docling.base_url'), '/');

        $this->info('DOCLING_ENABLED: '.($enabled ? 'true' : 'false'));
        $this->info('DOCLING_BASE_URL: '.$baseUrl);

        if (! $enabled) {
            $this->warn('Docling je isključen. U .env: DOCLING_ENABLED=true');
        }

        if ($baseUrl === '') {
            $this->error('DOCLING_BASE_URL nije podešen.');

            return self::FAILURE;
        }

        foreach (['/health', '/'] as $path) {
            try {
                $response = Http::connectTimeout(8)->timeout(15)->get($baseUrl.$path);
            } catch (\Throwable $e) {
                $this->error('Konekcija neuspešna: '.$e->getMessage());
                $this->line('');
                $this->line('Pokreni Docling na računaru:');
                $this->line('  docker compose --profile docling up -d docling');
                $this->line('  ili: pip install docling-serve && docling-serve run --host 0.0.0.0 --port 5001');
                $this->line('');
                $this->line('U .env:');
                $this->line('  DOCLING_ENABLED=true');
                $this->line('  DOCLING_BASE_URL=http://host.docker.internal:5001');
                $this->line('  php artisan config:clear');

                return self::FAILURE;
            }

            if ($response->successful()) {
                $this->info('Docling dostupan na '.$baseUrl.$path.' (HTTP '.$response->status().').');

                return self::SUCCESS;
            }
        }

        $this->error('Docling nije odgovorio na /health. Proveri da li servis sluša na '.$baseUrl);

        return self::FAILURE;
    }
}
