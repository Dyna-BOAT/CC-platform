<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TestAssistantOllamaCommand extends Command
{
    protected $signature = 'assistant:test-ollama';

    protected $description = 'Provera konekcije Laravel → Ollama (isti URL kao asistent)';

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('assistant.ollama.base_url'), '/');
        $model = (string) config('assistant.ollama.model');
        $tagsUrl = str_replace('/v1', '', $baseUrl).'/api/tags';

        $this->info('ASSISTANT_PROVIDER: '.config('assistant.provider'));
        $this->info('OLLAMA_BASE_URL: '.$baseUrl);
        $this->info('OLLAMA_MODEL: '.$model);
        $this->line('Testiram: '.$tagsUrl);

        try {
            $response = Http::connectTimeout(10)->timeout(15)->get($tagsUrl);

            if (! $response->successful()) {
                $this->error('HTTP '.$response->status().': '.$response->body());

                return self::FAILURE;
            }

            $models = collect($response->json('models', []))->pluck('name')->filter()->values();
            $this->info('Ollama dostupna. Modeli: '.$models->implode(', '));

            if ($models->isNotEmpty() && ! $models->contains($model)) {
                $this->warn('Model "'.$model.'" nije u listi. Pokrenite: ollama pull '.$model);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Konekcija neuspešna: '.$e->getMessage());
            $this->line('');
            $this->line('Ako je aplikacija u Dockeru, a Ollama u WSL:');
            $this->line('  1) OLLAMA_HOST=0.0.0.0 ollama serve');
            $this->line('  2) .env: OLLAMA_BASE_URL=http://host.docker.internal:11434/v1');
            $this->line('  3) docker compose up -d --force-recreate app');
            $this->line('  4) php artisan config:clear');
            $this->line('');
            $this->line('Ako je aplikacija na REMOTE serveru, a Ollama kod vas:');
            $this->line('  - host.docker.internal NE radi na serveru');
            $this->line('  - stavite javnu IP ili VPN IP vašeg računara u OLLAMA_BASE_URL');

            return self::FAILURE;
        }
    }
}
