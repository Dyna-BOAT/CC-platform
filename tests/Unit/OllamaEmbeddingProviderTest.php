<?php

namespace Tests\Unit;

use App\Services\AI\Embeddings\OllamaEmbeddingProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaEmbeddingProviderTest extends TestCase
{
    public function test_embeds_multiple_chunks_in_one_ollama_request(): void
    {
        config()->set('ai.ollama.base_url', 'http://ollama.test');
        config()->set('ai.ollama.embedding_model', 'nomic-embed-text');

        Http::fake([
            'http://ollama.test/api/embed' => Http::response([
                'embeddings' => [
                    [0.1, 0.2],
                    [0.3, 0.4],
                ],
            ]),
        ]);

        $vectors = app(OllamaEmbeddingProvider::class)->embedBatch([
            'Ručni iskop zemlje',
            'Nasipanje i zbijanje',
        ]);

        $this->assertSame([[0.1, 0.2], [0.3, 0.4]], $vectors);
        Http::assertSentCount(1);
    }
}
