<?php

namespace App\Services\AI\Pipeline;

use App\Models\AiDocument;
use App\Services\AI\Chunking\ChunkService;
use App\Services\AI\DTO\AiDocumentPayload;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;

class DocumentIngestPipeline
{
    public function __construct(
        private readonly DocumentTextExtractor $extractor,
        private readonly ChunkService $chunker,
        private readonly EmbeddingProviderInterface $embeddings,
        private readonly QdrantService $qdrant,
        private readonly QdrantCollectionManager $collections,
    ) {}

    /**
     * @return array{chunks: int, tokens: int, collection: string, point_ids: list<string>}
     */
    public function process(AiDocument $document): array
    {
        $text = $this->extractor->extract($document);
        if ($text === '') {
            throw new \InvalidArgumentException('Document has empty content.');
        }

        $chunks = $this->chunker->chunk($text);
        if ($chunks === []) {
            throw new \InvalidArgumentException('No chunks produced from document.');
        }

        $collectionKey = $document->collection_key ?: 'documents';
        $collection = $this->collections->fullName($collectionKey);

        if (! $this->qdrant->collectionExists($collection)) {
            $this->qdrant->createCollection($collection);
        }

        $pointIds = [];
        $tokenEstimate = 0;
        $embeddingBatchSize = max(1, (int) config('ai.embedding.batch_size', 16));

        foreach (array_chunk($chunks, $embeddingBatchSize) as $chunkBatch) {
            $vectors = $this->embeddings->embedBatch(
                array_map(fn ($chunk) => $chunk->text, $chunkBatch)
            );
            if (count($vectors) !== count($chunkBatch)) {
                throw new \RuntimeException('Embedding provider nije vratio vektor za svaki chunk.');
            }

            $points = [];
            foreach ($chunkBatch as $i => $chunk) {
                $pointId = $this->pointId($document->id, $chunk->index);
                $pointIds[] = $pointId;
                $tokenEstimate += max(1, (int) ceil(mb_strlen($chunk->text) / 4));

                $meta = new AiDocumentPayload(
                    projectId: $document->project_id,
                    documentId: (int) $document->id,
                    documentType: (string) $document->document_type,
                    source: (string) ($document->source ?: 'mysql'),
                    uploadedBy: $document->uploaded_by,
                    createdAt: optional($document->created_at)?->toIso8601String() ?? now()->toIso8601String(),
                    version: (int) ($document->version ?? 1),
                    status: (string) ($document->status ?: 'active'),
                    chunkIndex: $chunk->index,
                    collection: $collection,
                    extra: array_filter([
                        'title' => $document->title,
                        'external_id' => $document->external_id,
                        'drive_path' => $document->drive_path,
                        'mime_type' => $document->mime_type,
                        'source_url' => $document->source === 'web' ? $document->external_id : null,
                        'tender_id' => $document->tender_id,
                        'analiza_id' => $document->analiza_id,
                    ]),
                );

                $points[] = [
                    'id' => $pointId,
                    'vector' => $vectors[$i],
                    'payload' => array_merge($meta->toArray(), [
                        'text' => $chunk->text,
                    ]),
                ];
            }

            $this->qdrant->upsert($collection, $points);
        }

        return [
            'chunks' => count($chunks),
            'tokens' => $tokenEstimate,
            'collection' => $collection,
            'point_ids' => $pointIds,
        ];
    }

    public function pointId(int $documentId, int $chunkIndex): string
    {
        // Qdrant accepts UUID or unsigned int; use deterministic UUID-like hex string via hash
        $hex = substr(hash('sha256', $documentId.':'.$chunkIndex), 0, 32);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
