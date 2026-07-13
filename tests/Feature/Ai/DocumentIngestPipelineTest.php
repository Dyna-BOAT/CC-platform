<?php

namespace Tests\Feature\Ai;

use App\Models\AiDocument;
use App\Services\AI\Embeddings\FakeEmbeddingProvider;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Pipeline\DocumentIngestPipeline;
use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DocumentIngestPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai.provider' => 'fake',
            'ai.qdrant.host' => 'qdrant.test',
            'ai.qdrant.port' => 6333,
            'ai.qdrant.scheme' => 'http',
            'ai.embedding.dimensions' => 8,
            'ai.chunking.size' => 600,
            'ai.chunking.overlap' => 100,
        ]);
        $this->app->bind(EmbeddingProviderInterface::class, FakeEmbeddingProvider::class);
    }

    public function test_pipeline_chunks_embeds_and_upserts(): void
    {
        Http::fake([
            'http://qdrant.test:6333/collections/scp_contracts' => Http::response(['result' => []], 200),
            'http://qdrant.test:6333/collections/scp_contracts/points*' => Http::response([
                'result' => ['status' => 'completed'],
                'status' => 'ok',
            ], 200),
        ]);

        $doc = AiDocument::query()->create([
            'project_id' => 1,
            'document_type' => 'contract',
            'source' => 'mysql',
            'title' => 'Test ugovor',
            'content' => 'Ovo je tekst ugovora o izvođenju radova. '.str_repeat('Stavka ugovora. ', 20),
            'status' => 'active',
            'collection_key' => 'contracts',
            'version' => 1,
        ]);

        $result = app(DocumentIngestPipeline::class)->process($doc);

        $this->assertGreaterThan(0, $result['chunks']);
        $this->assertSame('scp_contracts', $result['collection']);
        $this->assertNotEmpty($result['point_ids']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && str_contains($request->url(), '/collections/scp_contracts/points');
        });
    }
}
