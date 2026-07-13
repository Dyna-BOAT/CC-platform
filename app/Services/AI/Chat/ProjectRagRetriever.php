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
     * Search AI collections for a project and return top hits by score.
     * For ugovor/plaćanje questions, prefer scp_contracts and demote plan_ugovaranja noise.
     *
     * @return list<SearchHit>
     */
    public function retrieve(Project $project, string $query, int $limit = 8): array
    {
        $intent = $this->detectIntent($query);
        $searchQuery = $this->expandQueryForIntent($query, $intent);
        $vector = $this->embeddings->embed($searchQuery);

        $preferredKeys = $this->preferredCollectionKeys($intent);
        $definitions = $this->collections->definitions();

        // Search preferred collections first with higher quota
        $merged = [];
        foreach ($definitions as $def) {
            $key = $def['key'];
            $isPreferred = $preferredKeys === [] || in_array($key, $preferredKeys, true);
            $quota = $isPreferred ? max(5, $limit) : 2;

            if (! $this->qdrant->collectionExists($def['name'])) {
                continue;
            }

            // For contract intents, skip noisy collections entirely on first pass
            if ($intent === 'contract_payment' && in_array($key, ['documents', 'meetings', 'site_reports', 'drawings', 'risks'], true)) {
                continue;
            }

            try {
                $raw = $this->qdrant->search($def['name'], $vector, $quota, [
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
                $payload['collection_key'] = $key;

                $score = (float) ($row['score'] ?? 0);
                $score = $this->adjustScore($score, $key, $text, $intent);

                $merged[] = new SearchHit(
                    text: $text,
                    score: $score,
                    metadata: $payload,
                    id: $row['id'] ?? null,
                );
            }
        }

        // Fallback: if contract intent found nothing useful, search all collections
        $hasUsefulContract = collect($merged)->contains(function (SearchHit $hit) {
            return str_contains(mb_strtolower($hit->text), 'uslovi plaćanja')
                || str_contains(mb_strtolower($hit->text), 'uslovi placanja')
                || ($hit->metadata['collection_key'] ?? '') === 'contracts';
        });

        if ($intent === 'contract_payment' && ! $hasUsefulContract) {
            foreach ($definitions as $def) {
                if (! $this->qdrant->collectionExists($def['name'])) {
                    continue;
                }
                try {
                    $raw = $this->qdrant->search($def['name'], $vector, 3, [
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
                    $payload['collection_key'] = $def['key'];
                    $merged[] = new SearchHit(
                        text: $text,
                        score: (float) ($row['score'] ?? 0) * 0.85,
                        metadata: $payload,
                        id: $row['id'] ?? null,
                    );
                }
            }
        }

        usort($merged, fn (SearchHit $a, SearchHit $b) => $b->score <=> $a->score);

        // Deduplicate by id
        $seen = [];
        $unique = [];
        foreach ($merged as $hit) {
            $id = (string) ($hit->id ?? md5($hit->text));
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $unique[] = $hit;
        }

        return array_slice($unique, 0, $limit);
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

    public function detectIntent(string $query): string
    {
        $q = mb_strtolower($query);

        if (preg_match('/rizik|ka[sš]njen|delay|reklamacij|mitigac|risk\b|analiz\w*\s+rizik|nedeljn\w*\s+risk/u', $q)) {
            return 'risk';
        }

        if (preg_match('/avansn\w*\s+plan|plan\s+avansa|predlo[zž]i\s+avans|raspored\s+avansa|avans(i|a)?\s+(za\s+)?podizvo/u', $q)
            || (str_contains($q, 'avans') && preg_match('/plan|predlo|raspored|tabela|pregled/u', $q))) {
            return 'avans_plan';
        }

        if (preg_match('/uslov(i|e)?\s+pla[cć]anj|avans|rok\s+pla[cć]anj|valuta\s+pla[cć]anj|ugovor(a|u|om)?\s+(investitor|podizvo)/u', $q)
            || (str_contains($q, 'ugovor') && preg_match('/pla[cć]anj|uslov|klauzul|obavez/u', $q))
            || str_contains($q, 'sumiraj uslove')) {
            // "avans" alone without plan → still contract_payment / uslovi; avans_plan caught above
            if (str_contains($q, 'avans') && ! preg_match('/uslov|pla[cć]anj|ugovor/u', $q) && preg_match('/plan|predlo|raspored/u', $q)) {
                return 'avans_plan';
            }

            return 'contract_payment';
        }

        if (preg_match('/tender|na[cč]in\s+tender|vrsta\s+projekta|na[cč]in\s+obra[cč]una/u', $q)) {
            return 'tender';
        }

        if (preg_match('/dinamik|opis\s+radova|stavk/u', $q)) {
            return 'dinamika';
        }

        if (preg_match('/nabavk|materijal|dobavlja/u', $q)) {
            return 'nabavka';
        }

        if (preg_match('/mail|dopis|rfi|rfc|komunikacij/u', $q)) {
            return 'comm_mail';
        }

        return 'general';
    }

    private function expandQueryForIntent(string $query, string $intent): string
    {
        return match ($intent) {
            'contract_payment' => $query."\nUslovi plaćanja ugovora investitora. Uslovi plaćanja ugovora podizvođača. Avans. Rok plaćanja.",
            'tender' => $query."\nVrsta projekta. Način tenderisanja. Način obračuna.",
            'risk' => $query."\nRizik kašnjenje reklamacija ugovor dinamika finansijski organizacioni.",
            default => $query,
        };
    }

    /**
     * @return list<string>
     */
    private function preferredCollectionKeys(string $intent): array
    {
        return match ($intent) {
            'contract_payment' => ['contracts'],
            'tender' => ['tenders'],
            'dinamika' => ['documents'],
            'nabavka' => ['documents'],
            'comm_mail' => ['meetings'],
            'risk' => ['risks', 'documents', 'contracts', 'meetings'],
            default => [],
        };
    }

    private function adjustScore(float $score, string $collectionKey, string $text, string $intent): float
    {
        $lower = mb_strtolower($text);

        if ($intent === 'contract_payment') {
            if ($collectionKey === 'contracts') {
                $score *= 1.35;
            }
            if (str_contains($lower, 'uslovi plaćanja') || str_contains($lower, 'uslovi placanja')) {
                $score *= 1.5;
            }
            // Demote plan ugovaranja / kooperant lists mistaken for contracts
            if ($collectionKey === 'documents' || str_contains($lower, 'plan ugovaranja') || str_contains($lower, 'kooperant')) {
                $score *= 0.55;
            }
            if (! str_contains($lower, 'uslovi') && str_contains($lower, 'status: povezano')) {
                $score *= 0.4;
            }
        }

        return $score;
    }
}
