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

        if ($intent === 'weather') {
            return [];
        }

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
                $filter = $this->buildSearchFilter((int) $project->id, $key);
                $raw = $this->qdrant->search($def['name'], $vector, $quota, $filter, true);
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

        // Global legal + kurirani web izvori
        if (in_array($intent, ['contract_payment', 'legal', 'risk', 'general'], true)) {
            $merged = array_merge($merged, $this->searchGlobalLegal($vector, max(3, (int) ceil($limit / 2)), $intent));
            $merged = array_merge($merged, $this->searchGlobalWeb($vector, max(3, (int) ceil($limit / 2)), $intent));
        }

        // Fallback: if contract intent found nothing useful, search all collections
        $hasUsefulContract = collect($merged)->contains(function (SearchHit $hit) {
            return str_contains(mb_strtolower($hit->text), 'uslovi plaćanja')
                || str_contains(mb_strtolower($hit->text), 'uslovi placanja')
                || ($hit->metadata['collection_key'] ?? '') === 'contracts'
                || ($hit->metadata['collection_key'] ?? '') === 'legal';
        });

        if ($intent === 'contract_payment' && ! $hasUsefulContract) {
            foreach ($definitions as $def) {
                if (! $this->qdrant->collectionExists($def['name'])) {
                    continue;
                }
                try {
                    $filter = $this->buildSearchFilter((int) $project->id, $def['key']);
                    $raw = $this->qdrant->search($def['name'], $vector, 3, $filter, true);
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
     * Project-scoped filter, except for global legal knowledge base.
     *
     * @return array<string, mixed>|null
     */
    private function buildSearchFilter(int $projectId, string $collectionKey): ?array
    {
        if (in_array($collectionKey, ['legal', 'web'], true)) {
            return null;
        }

        return [
            'must' => [
                [
                    'key' => 'project_id',
                    'match' => ['value' => $projectId],
                ],
            ],
        ];
    }

    /**
     * @return list<SearchHit>
     */
    private function searchGlobalLegal(array $vector, int $limit, string $intent): array
    {
        $name = $this->collections->fullName('legal');
        if (! $this->qdrant->collectionExists($name)) {
            return [];
        }

        try {
            // No project filter: global legal corpus
            $raw = $this->qdrant->search($name, $vector, $limit, null, true);
        } catch (\Throwable) {
            return [];
        }

        $hits = [];
        foreach ($raw as $row) {
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
            $text = (string) ($payload['text'] ?? '');
            unset($payload['text']);
            $payload['collection'] = $name;
            $payload['collection_key'] = 'legal';

            $score = (float) ($row['score'] ?? 0);
            $score = $this->adjustScore($score, 'legal', $text, $intent);

            $hits[] = new SearchHit(
                text: $text,
                score: $score,
                metadata: $payload,
                id: $row['id'] ?? null,
            );
        }

        return $hits;
    }

    /**
     * @return list<SearchHit>
     */
    private function searchGlobalWeb(array $vector, int $limit, string $intent): array
    {
        $name = $this->collections->fullName('web');
        if (! $this->qdrant->collectionExists($name)) {
            return [];
        }

        try {
            $raw = $this->qdrant->search($name, $vector, $limit, null, true);
        } catch (\Throwable) {
            return [];
        }

        $hits = [];
        foreach ($raw as $row) {
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
            $text = (string) ($payload['text'] ?? '');
            unset($payload['text']);
            $payload['collection'] = $name;
            $payload['collection_key'] = 'web';

            $score = (float) ($row['score'] ?? 0);
            $score = $this->adjustScore($score, 'web', $text, $intent);

            $hits[] = new SearchHit(
                text: $text,
                score: $score,
                metadata: $payload,
                id: $row['id'] ?? null,
            );
        }

        return $hits;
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
            $sourceUrl = $meta['source_url'] ?? '';
            $collection = $meta['collection'] ?? '';
            $blocks[] = sprintf(
                "[%d] tip=%s score=%.3f kolekcija=%s %s%s\n%s",
                $i + 1,
                $type,
                $hit->score,
                $collection,
                $title !== '' ? "naslov=\"{$title}\"" : '',
                $sourceUrl !== '' ? " url=\"{$sourceUrl}\"" : '',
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

        if (preg_match('/zakon|planiranj\w*\s+i\s+izgradnj|pravn\w*\s+okvir|ugovorn\w*\s+obavez|podizvo[dđ]a[cč]|investitor.*rok|rok.*investitor/u', $q)) {
            if (preg_match('/zakon|planiranj|pravn\w*\s+okvir|ugovorn\w*\s+obavez/u', $q)) {
                return 'legal';
            }
        }

        if (preg_match('/uslov(i|e)?\s+pla[cć]anj|avans|rok\s+pla[cć]anj|valuta\s+pla[cć]anj|ugovor(a|u|om)?\s+(investitor|podizvo)/u', $q)
            || (str_contains($q, 'ugovor') && preg_match('/pla[cć]anj|uslov|klauzul|obavez|rok/u', $q))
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

        if ($this->isTeamRoleIntent($q)) {
            return 'team_role';
        }

        if (preg_match('/mail|dopis|rfi|rfc|komunikacij/u', $q)) {
            return 'comm_mail';
        }

        if ($this->isWeatherIntent($q)) {
            return 'weather';
        }

        return 'general';
    }

    private function isTeamRoleIntent(string $q): bool
    {
        if (preg_match('/matric\w*\s+komunikacij|tim\s+(na\s+)?projekt|ko\s+(je|su)\s+na\s+projekt|pregled\s+tim|lista\s+tim/u', $q)) {
            return true;
        }

        if (preg_match('/\b(project\s*man\w*|\bpm\b|menad[zž]er\s+projekta|rukovodilac\s+projekta|koordinator\s+projekta)\b/u', $q)
            && preg_match('/ko\s+(je|su)|koje?\s+|pretra[zž]|matric|tim|projekt|uloga|na\s+projekt/u', $q)) {
            return true;
        }

        if (preg_match('/ko\s+(je|su)\s+.*(investitor|projektant|nadz?or|nadyor|izvo[dđ]a[cč]|project\s*man\w*|\bpm\b)/u', $q)) {
            return true;
        }

        return preg_match('/\b(investitor|projektant|nadz?or|nadyor)\b/u', $q) === 1
            && preg_match('/ko\s+(je|su)|uloga|matric|tim|na\s+projekt|pretra[zž]/u', $q) === 1;
    }

    private function isWeatherIntent(string $q): bool
    {
        if (preg_match('/vremenska\s+prognoz|prognoza\s+vremena|meteorolog|\bmeteo\b|internet.*prognoz|prognoz\w*\s+.*internet/u', $q)) {
            return true;
        }

        if (preg_match('/koja\s+je\s+prognoz|kakva\s+je\s+prognoz|kakvo\s+je\s+vreme|prognoz\w*\s+(za|u)\s+|vreme\s+(za|u)\s+|naredn\w*\s+dan|narednih\s+dana/u', $q)) {
            return true;
        }

        if (preg_match('/\b(beograd|novi\s+sad|ni[sš]|kragujevac|subotica|zrenjanin)\b/u', $q)
            && preg_match('/\b(vreme|prognoz|temperatur|padav|ki[sš])\b/u', $q)) {
            return true;
        }

        if (preg_match('/pad\s+ki[sš]|padati\s+ki[sš]|pada\s+ki[sš]|da\s+li\s+pada|pasti\s+ki[sš]|padne\s+ki[sš]|ce\s+pasti|će\s+pasti|da\s+li\s+ce\s+pasti|da\s+li\s+će\s+pasti|kada\s+(ce|će)\s+(da\s+)?pad|kada\s+(ce|će)\s+past|\bpasti\s+ki[sš]|padavine|pad\s+sn(e|eg)ga/u', $q)) {
            return true;
        }

        if (preg_match('/\bki[sš]a\b|\bsneg\b|temperatur|oblač|jak\s+vetar|\bvetar\b|vlaga|hladno|toplo|mraz/u', $q)
            && preg_match('/gradili|lokacij|sutra|prekosutra|danas|jutro|popodne|večeras|veceras|nedelj|vikend/u', $q)) {
            return true;
        }

        if (preg_match('/gradili/u', $q) && preg_match('/vreme|prognoz|ki[sš]|sneg|padav|temperatur|vetar/u', $q)) {
            return true;
        }

        return preg_match('/temperatur\w*\s+(na\s+)?gradili|ki[sš]a\s+(na\s+)?gradili/u', $q) === 1;
    }

    private function expandQueryForIntent(string $query, string $intent): string
    {
        return match ($intent) {
            'contract_payment' => $query."\nUslovi plaćanja ugovora investitora. Uslovi plaćanja ugovora podizvođača. Avans. Rok plaćanja. Zakon o planiranju i izgradnji.",
            'legal' => $query."\nZakon o planiranju i izgradnji. Ugovorne obaveze. Rokovi. Investitor. Podizvođač. Izvođač radova.",
            'tender' => $query."\nVrsta projekta. Način tenderisanja. Način obračuna.",
            'risk' => $query."\nRizik kašnjenje reklamacija ugovor dinamika finansijski organizacioni.",
            'weather' => $query."\nVremenska prognoza kiša padavine temperatura vetar oblačnost.",
            default => $query,
        };
    }

    /**
     * @return list<string>
     */
    private function preferredCollectionKeys(string $intent): array
    {
        return match ($intent) {
            'contract_payment' => ['contracts', 'legal', 'web'],
            'legal' => ['legal', 'web', 'contracts'],
            'tender' => ['tenders'],
            'dinamika' => ['documents'],
            'nabavka' => ['documents'],
            'comm_mail' => ['meetings'],
            'risk' => ['risks', 'documents', 'contracts', 'legal', 'meetings'],
            'weather' => ['web'],
            default => [],
        };
    }

    private function adjustScore(float $score, string $collectionKey, string $text, string $intent): float
    {
        $lower = mb_strtolower($text);

        if ($intent === 'contract_payment' || $intent === 'legal') {
            if ($collectionKey === 'contracts') {
                $score *= 1.35;
            }
            if ($collectionKey === 'legal') {
                $score *= 1.4;
            }
            if ($collectionKey === 'web') {
                $score *= 1.25;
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

        if ($intent === 'weather') {
            if ($collectionKey === 'web') {
                $score *= 2.5;
            }
            if ($collectionKey === 'legal') {
                $score *= 0.1;
            }
            if (str_contains($lower, 'paragraf') || str_contains($lower, 'radno vreme')) {
                $score *= 0.05;
            }
            if (preg_match('/ki[sš]|padav|prognoz|mm\b|°|oblač|sunč|vetar|temperatur|vlaga|meteo/u', $lower)) {
                $score *= 1.8;
            }
        }

        return $score;
    }
}
