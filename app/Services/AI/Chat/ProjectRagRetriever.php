<?php

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Services\AI\DTO\SearchHit;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;

class ProjectRagRetriever
{
    public function __construct(
        private readonly EmbeddingProviderInterface $embeddings,
        private readonly QdrantService $qdrant,
        private readonly QdrantCollectionManager $collections,
    ) {}

    /**
     * Search all AI collections for a project and return top hits by score.
     *
     * @return list<SearchHit>
     */
    public function retrieve(Project $project, string $query, int $limit = 8): array
    {
        $vector = $this->embeddings->embed($query);

        $perCollection = max(3, (int) ceil($limit / 2));
        $merged = [];

        foreach ($this->collections->definitions() as $def) {
            if (! $this->qdrant->collectionExists($def['name'])) {
                continue;
            }
            try {
                $raw = $this->qdrant->search($def['name'], $vector, $perCollection, [
                    'must' => [
                        [
                            'key' => 'project_id',
                            'match' => ['value' => (int) $project->id],
                        ],
                    ],
                ], true);
            } catch (\Throwable) {
                continue;
            }

            foreach ($raw as $row) {
                $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
                $text = (string) ($payload['text'] ?? '');
                unset($payload['text']);
                $payload['collection'] = $def['name'];
                $merged[] = new SearchHit(
                    text: $text,
                    score: (float) ($row['score'] ?? 0),
                    metadata: $payload,
                    id: $row['id'] ?? null,
                );
            }
        }

        usort($merged, fn (SearchHit $a, SearchHit $b) => $b->score <=> $a->score);

        return array_slice($merged, 0, $limit);
    }

    /**
     * @param  list<SearchHit>  $hits
     */
    public function buildContext(array $hits): string
    {
        if ($hits === []) {
            return '(Nema pronađenih relevantnih zapisa u Qdrant indeksu za ovaj projekat.)';
        }

        $blocks = [];
        foreach ($hits as $i => $hit) {
            $meta = $hit->metadata;
            $type = $meta['document_type'] ?? 'dokument';
            $title = $meta['title'] ?? '';
            $collection = $meta['collection'] ?? '';
            $blocks[] = sprintf(
                "[%d] tip=%s score=%.3f kolekcija=%s %s\n%s",
                $i + 1,
                $type,
                $hit->score,
                $collection,
                $title !== '' ? "naslov=\"{$title}\"" : '',
                $hit->text
            );
        }

        return implode("\n\n---\n\n", $blocks);
    }
}
