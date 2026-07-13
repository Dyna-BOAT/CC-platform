<?php

namespace App\Console\Commands;

use App\Models\AiSetting;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class AiInitCommand extends Command
{
    protected $signature = 'ai:init';

    protected $description = 'Check Qdrant connection, create AI collections, store initial settings';

    public function handle(QdrantService $qdrant, QdrantCollectionManager $collections): int
    {
        $this->info('Checking Qdrant connection…');
        $health = $qdrant->health();

        if (! ($health['ok'] ?? false)) {
            $this->error('Qdrant health check failed: '.($health['body'] ?? 'unknown'));

            return self::FAILURE;
        }

        $this->info('Qdrant OK ('.$qdrant->baseUrl().')');

        $this->info('Ensuring collections…');
        $created = $collections->ensureAllCollections();
        foreach ($collections->definitions() as $def) {
            $mark = in_array($def['name'], $created, true) ? 'created' : 'exists';
            $this->line("  [{$mark}] {$def['name']} — {$def['purpose']}");
        }

        $ollamaOk = $this->pingOllama();
        $this->line('Ollama: '.($ollamaOk ? 'reachable' : 'unreachable (embeddings will fail until available)'));

        AiSetting::put('ai.provider', config('ai.provider'));
        AiSetting::put('ai.vector_db', config('ai.vector_db'));
        AiSetting::put('ai.qdrant.prefix', $collections->prefix());
        AiSetting::put('ai.embedding.dimensions', config('ai.embedding.dimensions'));
        AiSetting::put('ai.ollama.embedding_model', config('ai.ollama.embedding_model'));
        AiSetting::put('ai.init_at', now()->toIso8601String());
        AiSetting::put('ai.qdrant.health', $health['ok'] ? 'ok' : 'fail');

        $this->info('Initial AI settings stored.');

        return self::SUCCESS;
    }

    private function pingOllama(): bool
    {
        try {
            $base = rtrim((string) config('ai.ollama.base_url'), '/');
            $response = Http::timeout(5)->get($base.'/api/tags');

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
