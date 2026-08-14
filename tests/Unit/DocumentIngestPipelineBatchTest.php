<?php

namespace Tests\Unit;

use App\Models\AiDocument;
use App\Services\AI\Chunking\ChunkService;
use App\Services\AI\Embeddings\FakeEmbeddingProvider;
use App\Services\AI\Pipeline\DocumentIngestPipeline;
use App\Services\AI\Pipeline\DocumentTextExtractor;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use Mockery;
use Tests\TestCase;

class DocumentIngestPipelineBatchTest extends TestCase
{
    public function test_large_document_is_embedded_and_upserted_in_batches(): void
    {
        config()->set('ai.embedding.dimensions', 8);
        config()->set('ai.embedding.batch_size', 2);
        config()->set('ai.chunking.size', 80);
        config()->set('ai.chunking.overlap', 0);
        config()->set('ai.qdrant.collection_prefix', 'scp_');
        config()->set('ai.collections.normativi.name', 'normativi');

        $qdrant = Mockery::mock(QdrantService::class);
        $qdrant->shouldReceive('collectionExists')->once()->with('scp_normativi')->andReturn(true);
        $qdrant->shouldReceive('upsert')->atLeast()->twice()->withArgs(
            fn (string $collection, array $points) => $collection === 'scp_normativi'
                && count($points) >= 1
                && count($points) <= 2
        );

        $pipeline = new DocumentIngestPipeline(
            new DocumentTextExtractor,
            new ChunkService,
            new FakeEmbeddingProvider,
            $qdrant,
            new QdrantCollectionManager($qdrant),
        );

        $document = new AiDocument([
            'document_type' => 'normativ',
            'source' => 'normativ_pdf',
            'title' => 'Normativi',
            'content' => str_repeat('Ručni iskop zemlje i nasipanje. ', 20),
            'status' => 'active',
            'collection_key' => 'normativi',
            'version' => 1,
        ]);
        $document->id = 77;
        $document->created_at = now();

        $result = $pipeline->process($document);

        $this->assertGreaterThan(2, $result['chunks']);
        $this->assertSame('scp_normativi', $result['collection']);
        $this->assertCount($result['chunks'], $result['point_ids']);
    }
}
