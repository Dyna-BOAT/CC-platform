<?php

namespace Tests\Feature\Ai;

use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QdrantServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai.qdrant.host' => 'qdrant.test',
            'ai.qdrant.port' => 6333,
            'ai.qdrant.scheme' => 'http',
            'ai.embedding.dimensions' => 4,
        ]);
    }

    public function test_health_ok(): void
    {
        Http::fake([
            'http://qdrant.test:6333/readyz' => Http::response('ok', 200),
        ]);

        $result = app(QdrantService::class)->health();

        $this->assertTrue($result['ok']);
        $this->assertSame(200, $result['status']);
    }

    public function test_create_collection(): void
    {
        Http::fake([
            'http://qdrant.test:6333/collections/scp_documents' => Http::response([
                'result' => true,
                'status' => 'ok',
            ], 200),
        ]);

        $result = app(QdrantService::class)->createCollection('scp_documents', 4);

        $this->assertSame('ok', $result['status'] ?? null);
        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && str_contains($request->url(), '/collections/scp_documents')
                && ($request['vectors']['size'] ?? null) === 4;
        });
    }

    public function test_upsert_and_search_and_delete(): void
    {
        Http::fake([
            'http://qdrant.test:6333/collections/scp_documents/points*' => Http::sequence()
                ->push(['result' => ['status' => 'completed'], 'status' => 'ok'], 200)
                ->push([
                    'result' => [
                        [
                            'id' => '11111111-1111-1111-1111-111111111111',
                            'score' => 0.91,
                            'payload' => ['text' => 'ugovor', 'document_type' => 'contract'],
                        ],
                    ],
                    'status' => 'ok',
                ], 200)
                ->push(['result' => ['status' => 'completed'], 'status' => 'ok'], 200),
        ]);

        $svc = app(QdrantService::class);

        $upsert = $svc->upsert('scp_documents', [
            [
                'id' => '11111111-1111-1111-1111-111111111111',
                'vector' => [0.1, 0.2, 0.3, 0.4],
                'payload' => ['text' => 'ugovor'],
            ],
        ]);
        $this->assertSame('ok', $upsert['status'] ?? null);

        $hits = $svc->search('scp_documents', [0.1, 0.2, 0.3, 0.4], 5);
        $this->assertCount(1, $hits);
        $this->assertSame('ugovor', $hits[0]['payload']['text'] ?? null);

        $deleted = $svc->deletePoint('scp_documents', '11111111-1111-1111-1111-111111111111');
        $this->assertSame('ok', $deleted['status'] ?? null);
    }

    public function test_collection_exists(): void
    {
        Http::fake([
            'http://qdrant.test:6333/collections/scp_contracts' => Http::response(['result' => []], 200),
            'http://qdrant.test:6333/collections/missing' => Http::response(['status' => 'error'], 404),
        ]);

        $svc = app(QdrantService::class);
        $this->assertTrue($svc->collectionExists('scp_contracts'));
        $this->assertFalse($svc->collectionExists('missing'));
    }
}
