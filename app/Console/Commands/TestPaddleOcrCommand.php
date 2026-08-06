<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TestPaddleOcrCommand extends Command
{
    protected $signature = 'paddleocr:test';

    protected $description = 'Provera konekcije Laravel → PaddleOCR (isti obrazac kao assistant:test-ollama)';

    public function handle(): int
    {
        $enabled = (bool) config('ai.paddleocr.enabled', false);
        $baseUrl = rtrim((string) config('ai.paddleocr.base_url'), '/');
        $healthUrl = $baseUrl.'/';

        $this->info('PADDLEOCR_ENABLED: '.($enabled ? 'true' : 'false'));
        $this->info('PADDLEOCR_BASE_URL: '.$baseUrl);
        $this->line('Testiram: '.$healthUrl);

        if (! $enabled) {
            $this->warn('PaddleOCR je isključen. U .env: PADDLEOCR_ENABLED=true');
        }

        if ($baseUrl === '') {
            $this->error('PADDLEOCR_BASE_URL nije podešen.');

            return self::FAILURE;
        }

        try {
            $response = Http::connectTimeout(10)->timeout(20)->get($healthUrl);

            if (! $response->successful()) {
                $this->error('HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300));

                return self::FAILURE;
            }

            $json = $response->json() ?? [];
            $this->info('PaddleOCR dostupan. status='.($json['status'] ?? 'OK')
                .' lang='.($json['lang'] ?? '?')
                .' service='.($json['service'] ?? 'PaddleOCR'));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Konekcija neuspešna: '.$e->getMessage());
            $this->line('');
            $this->line('Isti model kao Ollama / Project Assistant — servis na TVOM računaru, URL u server .env:');
            $this->line('');
            $this->line('Na računaru:');
            $this->line('  cd ~/paddleocr-api && source venv/bin/activate');
            $this->line('  uvicorn main:app --host 0.0.0.0 --port 8092');
            $this->line('');
            $this->line('Ako je Collision na istom PC-u (Docker):');
            $this->line('  PADDLEOCR_BASE_URL=http://host.docker.internal:8092');
            $this->line('');
            $this->line('Ako je Collision na REMOTE serveru (kao Ollama):');
            $this->line('  - host.docker.internal NE radi sa servera ka tvom PC-u');
            $this->line('  - u .env stavi IP / tunel do tvog računara, npr.:');
            $this->line('    PADDLEOCR_BASE_URL=http://TVOJA_IP:8092');
            $this->line('    ili Cloudflare quick tunnel (kao Whisper):');
            $this->line('    cloudflared tunnel --url http://127.0.0.1:8092');
            $this->line('    PADDLEOCR_BASE_URL=https://xxxx.trycloudflare.com');
            $this->line('  PADDLEOCR_ENABLED=true');
            $this->line('  php artisan config:clear');

            return self::FAILURE;
        }
    }
}
