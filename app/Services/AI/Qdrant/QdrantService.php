<?php

namespace App\Services\AI\Qdrant;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class QdrantService
{
    public function baseUrl(): string
    {
        $scheme = rtrim((string) config('ai.qdrant.scheme', 'http'), ':/');
        $host = (string) config('ai.qdrant.host', 'qdrant');
        $port = (int) config('ai.qdrant.port', 6333);

        return sprintf('%s://%s:%d', $scheme, $host, $port);
    }

    public function health(): array
    {
        $response = $this->client()->get($this->baseUrl().'/readyz');

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => $response->body(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCollections(): array
    {
        $response = $this->client()->get($this->baseUrl().'/collections');
        $this->assertOk($response, 'listCollections');

        $result = $response->json('result.collections') ?? [];

        return is_array($result) ? array_values($result) : [];
    }

    public function collectionExists(string $name): bool
    {
        $response = $this->client()->get($this->baseUrl().'/collections/'.rawurlencode($name));

        return $response->successful();
    }

    public function createCollection(
        string $name,
        ?int $vectorSize = null,
        ?string $distance = null,
    ): array {
        $size = $vectorSize ?? (int) config('ai.embedding.dimensions', 768);
        $dist = $distance ?? (string) config('ai.embedding.distance', 'Cosine');

        $response = $this->client()->put($this->baseUrl().'/collections/'.rawurlencode($name), [
            'vectors' => [
                'size' => $size,
                'distance' => $dist,
            ],
        ]);

        $this->assertOk($response, 'createCollection');

        return $response->json() ?? ['status' => 'ok'];
    }

    public function deleteCollection(string $name): array
    {
        $response = $this->client()->delete($this->baseUrl().'/collections/'.rawurlencode($name));
        $this->assertOk($response, 'deleteCollection');

        return $response->json() ?? ['status' => 'ok'];
    }

    /**
     * @param  list<array{id: int|string, vector: list<float>, payload?: array<string, mixed>}>  $points
     */
    public function upsert(string $collection, array $points, bool $wait = true): array
    {
        $url = $this->baseUrl().'/collections/'.rawurlencode($collection).'/points'
            .($wait ? '?wait=true' : '?wait=false');

        $response = $this->client()->put($url, [
            'points' => $points,
        ]);

        $this->assertOk($response, 'upsert');

        return $response->json() ?? ['status' => 'ok'];
    }

    public function deletePoint(string $collection, int|string $pointId, bool $wait = true): array
    {
        $url = $this->baseUrl().'/collections/'.rawurlencode($collection).'/points/delete'
            .($wait ? '?wait=true' : '?wait=false');

        $response = $this->client()->post($url, [
            'points' => [$pointId],
        ]);

        $this->assertOk($response, 'deletePoint');

        return $response->json() ?? ['status' => 'ok'];
    }

    /**
     * @param  list<float>  $vector
     * @param  array<string, mixed>|null  $filter
     * @return list<array<string, mixed>>
     */
    public function search(
        string $collection,
        array $vector,
        int $limit = 10,
        ?array $filter = null,
        bool $withPayload = true,
    ): array {
        $payload = [
            'vector' => $vector,
            'limit' => $limit,
            'with_payload' => $withPayload,
        ];

        if ($filter !== null) {
            $payload['filter'] = $filter;
        }

        $response = $this->client()->post(
            $this->baseUrl().'/collections/'.rawurlencode($collection).'/points/search',
            $payload
        );

        $this->assertOk($response, 'search');

        $result = $response->json('result') ?? [];

        return is_array($result) ? array_values($result) : [];
    }

    /**
     * @param  array<string, mixed>|null  $filter
     * @return array{points: list<array<string, mixed>>, next_page_offset: mixed}
     */
    public function scroll(
        string $collection,
        int $limit = 100,
        mixed $offset = null,
        ?array $filter = null,
        bool $withPayload = true,
        bool $withVector = false,
    ): array {
        $payload = [
            'limit' => $limit,
            'with_payload' => $withPayload,
            'with_vector' => $withVector,
        ];

        if ($offset !== null) {
            $payload['offset'] = $offset;
        }

        if ($filter !== null) {
            $payload['filter'] = $filter;
        }

        $response = $this->client()->post(
            $this->baseUrl().'/collections/'.rawurlencode($collection).'/points/scroll',
            $payload
        );

        $this->assertOk($response, 'scroll');

        return [
            'points' => array_values($response->json('result.points') ?? []),
            'next_page_offset' => $response->json('result.next_page_offset'),
        ];
    }

    public function collectionInfo(string $name): array
    {
        $response = $this->client()->get($this->baseUrl().'/collections/'.rawurlencode($name));
        $this->assertOk($response, 'collectionInfo');

        return $response->json('result') ?? [];
    }

    public function countPoints(string $collection): int
    {
        $response = $this->client()->post(
            $this->baseUrl().'/collections/'.rawurlencode($collection).'/points/count',
            ['exact' => true]
        );

        if (! $response->successful()) {
            return 0;
        }

        return (int) ($response->json('result.count') ?? 0);
    }

    private function client(): PendingRequest
    {
        $request = Http::timeout((int) config('ai.qdrant.timeout', 30))
            ->acceptJson()
            ->asJson();

        $apiKey = config('ai.qdrant.api_key');
        if (is_string($apiKey) && $apiKey !== '') {
            $request = $request->withHeaders(['api-key' => $apiKey]);
        }

        return $request;
    }

    private function assertOk(\Illuminate\Http\Client\Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Qdrant %s failed [%d]: %s',
            $action,
            $response->status(),
            $response->body()
        ));
    }
}
