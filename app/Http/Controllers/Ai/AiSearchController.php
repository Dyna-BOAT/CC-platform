<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\AI\DTO\SearchHit;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiSearchController extends Controller
{
    public function __invoke(
        Request $request,
        EmbeddingProviderInterface $embeddings,
        QdrantService $qdrant,
        QdrantCollectionManager $collections,
    ): JsonResponse {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:2000'],
            'collection' => ['nullable', 'string', 'max:128'],
            'project_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $validated['q'];
        $limit = (int) ($validated['limit'] ?? 10);
        $collection = $validated['collection']
            ?? $collections->fullName('documents');

        if (! str_starts_with($collection, $collections->prefix())) {
            $collection = $collections->fullName($collection);
        }

        $vector = $embeddings->embed($query);

        $filter = null;
        if (! empty($validated['project_id'])) {
            $filter = [
                'must' => [
                    [
                        'key' => 'project_id',
                        'match' => ['value' => (int) $validated['project_id']],
                    ],
                ],
            ];
        }

        $raw = $qdrant->search($collection, $vector, $limit, $filter, true);

        $hits = array_map(function (array $row) {
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
            $text = (string) ($payload['text'] ?? '');
            unset($payload['text']);

            return (new SearchHit(
                text: $text,
                score: (float) ($row['score'] ?? 0),
                metadata: $payload,
                id: $row['id'] ?? null,
            ))->toArray();
        }, $raw);

        return response()->json([
            'query' => $query,
            'collection' => $collection,
            'hits' => $hits,
        ]);
    }
}
