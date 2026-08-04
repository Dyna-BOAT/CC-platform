<?php

namespace App\Services\AI\Chat;

use App\Models\Tender;
use App\Services\AI\DTO\SearchHit;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use App\Services\Tender\TenderDokumentacijaQdrantIndexer;

/**
 * RAG nad tenderskom dokumentacijom indeksiranom iz Analiza dokumentacije (scp_tenders + tender_id).
 */
class TenderRagRetriever
{
    public function __construct(
        private readonly EmbeddingProviderInterface $embeddings,
        private readonly QdrantService $qdrant,
        private readonly QdrantCollectionManager $collections,
    ) {}

    /**
     * @return list<SearchHit>
     */
    public function retrieve(Tender $tender, string $query, int $limit = 12, ?int $analizaId = null): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $vector = $this->embeddings->embed($query);
        $collection = $this->collections->fullName(TenderDokumentacijaQdrantIndexer::COLLECTION_KEY);

        if (! $this->qdrant->collectionExists($collection)) {
            return [];
        }

        $must = [
            [
                'key' => 'tender_id',
                'match' => ['value' => (int) $tender->id],
            ],
            [
                'key' => 'source',
                'match' => ['value' => TenderDokumentacijaQdrantIndexer::SOURCE],
            ],
        ];

        if ($analizaId) {
            $must[] = [
                'key' => 'analiza_id',
                'match' => ['value' => $analizaId],
            ];
        }

        $filter = ['must' => $must];

        try {
            $raw = $this->qdrant->search($collection, $vector, $limit, $filter, true);
        } catch (\Throwable) {
            return [];
        }

        $hits = [];
        foreach ($raw as $row) {
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
            $text = (string) ($payload['text'] ?? '');
            unset($payload['text']);
            $payload['collection'] = $collection;
            $payload['collection_key'] = TenderDokumentacijaQdrantIndexer::COLLECTION_KEY;

            $hits[] = new SearchHit(
                text: $text,
                score: (float) ($row['score'] ?? 0),
                metadata: $payload,
                id: $row['id'] ?? null,
            );
        }

        usort($hits, fn (SearchHit $a, SearchHit $b) => $b->score <=> $a->score);

        return array_slice($hits, 0, $limit);
    }

    /**
     * @param  list<SearchHit>  $hits
     */
    public function buildContext(array $hits, int $maxChars = 12000): string
    {
        $parts = [];
        $used = 0;
        foreach ($hits as $i => $hit) {
            $title = $hit->metadata['title'] ?? $hit->metadata['drive_path'] ?? 'izvor';
            $block = '['.($i + 1).'] '.$title." (score=".round($hit->score, 3).")\n".$hit->text;
            if ($used + mb_strlen($block) > $maxChars) {
                break;
            }
            $parts[] = $block;
            $used += mb_strlen($block);
        }

        return implode("\n\n---\n\n", $parts);
    }
}
