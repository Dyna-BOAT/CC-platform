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

            // Normativi su globalna zbirka. Za ovaj intent ne obilazi ostale
            // kolekcije jer to usporava kratka stručna pitanja.
            if ($intent === 'normativi' && $key !== 'normativi') {
                continue;
            }

            $isPreferred = $preferredKeys === [] || in_array($key, $preferredKeys, true);
            $quota = $isPreferred ? max(5, $limit) : 2;

            if (! $this->qdrant->collectionExists($def['name'])) {
                continue;
            }

            // For contract / drive intents, skip noisy collections on first pass
            if (in_array($intent, ['contract_payment', 'project_drive'], true)
                && in_array($key, ['meetings', 'drawings', 'risks', 'legal', 'web'], true)) {
                continue;
            }
            if ($intent === 'contract_payment' && in_array($key, ['documents', 'site_reports'], true)) {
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
                $score = $this->adjustScore($score, $key, $text, $intent, $payload);

                $merged[] = new SearchHit(
                    text: $text,
                    score: $score,
                    metadata: $payload,
                    id: $row['id'] ?? null,
                );
            }
        }

        // Global legal + kurirani web — ne za Drive dokumenta projekta
        if (in_array($intent, ['legal', 'risk', 'general'], true)) {
            $merged = array_merge($merged, $this->searchGlobalLegal($vector, max(3, (int) ceil($limit / 2)), $intent));
            $merged = array_merge($merged, $this->searchGlobalWeb($vector, max(3, (int) ceil($limit / 2)), $intent));
        } elseif ($intent === 'contract_payment') {
            // Slab legal fallback samo ako nema project contracts
            $hasProjectContract = collect($merged)->contains(
                fn (SearchHit $hit) => ($hit->metadata['collection_key'] ?? '') === 'contracts'
            );
            if (! $hasProjectContract) {
                $merged = array_merge($merged, $this->searchGlobalLegal($vector, 2, $intent));
            }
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
        if (in_array($collectionKey, ['legal', 'web', 'normativi'], true)) {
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
            $score = $this->adjustScore($score, 'legal', $text, $intent, $payload);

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
            $score = $this->adjustScore($score, 'web', $text, $intent, $payload);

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
            $drivePath = $meta['drive_path'] ?? '';
            $collection = $meta['collection'] ?? '';
            $blocks[] = sprintf(
                "[%d] tip=%s score=%.3f kolekcija=%s source=%s %s%s%s\n%s",
                $i + 1,
                $type,
                $hit->score,
                $collection,
                $meta['source'] ?? '?',
                $title !== '' ? "naslov=\"{$title}\"" : '',
                $drivePath !== '' ? " drive_path=\"{$drivePath}\"" : '',
                $sourceUrl !== '' ? " url=\"{$sourceUrl}\"" : '',
                $hit->text
            );
        }

        return implode("\n\n---\n\n", $blocks);
    }

    public function detectIntent(string $query): string
    {
        $q = mb_strtolower($query);

        // Eksplicitno: dokumenta / ugovori sa Drive-a projekta (ne globalni zakoni)
        if ($this->isProjectDriveIntent($q)) {
            return 'project_drive';
        }

        if (preg_match('/rizik|ka[sš]njen|delay|reklamacij|mitigac|risk\b|analiz\w*\s+rizik|nedeljn\w*\s+risk/u', $q)) {
            return 'risk';
        }

        if (preg_match('/avansn\w*\s+plan|plan\s+avansa|predlo[zž]i\s+avans|raspored\s+avansa|avans(i|a)?\s+(za\s+)?podizvo/u', $q)
            || (str_contains($q, 'avans') && preg_match('/plan|predlo|raspored|tabela|pregled/u', $q))) {
            return 'avans_plan';
        }

        if (preg_match('/zakon|planiranj\w*\s+i\s+izgradnj|pravn\w*\s+okvir|ugovorn\w*\s+obavez|investitor.*rok|rok.*investitor/u', $q)) {
            if (preg_match('/zakon|planiranj|pravn\w*\s+okvir|ugovorn\w*\s+obavez/u', $q)
                && ! preg_match('/\b(drive|dokument\w*\s+projekt|fajl\w*\s+na\s+drive)\b/u', $q)) {
                return 'legal';
            }
        }

        if (preg_match('/\bnormativ\w*|\bnormama?\b|standard\w*\s+rada|utro[sš]ak\s+(materijala|rada)|gra[dđ]evinsk\w*\s+norm/u', $q)) {
            return 'normativi';
        }

        if (preg_match('/uslov(i|e)?\s+pla[cć]anj|avans|rok\s+pla[cć]anj|valuta\s+pla[cć]anj|ugovor(a|u|om)?\s+(investitor|podizvo)/u', $q)
            || (str_contains($q, 'ugovor') && preg_match('/pla[cć]anj|uslov|klauzul|obavez|rok/u', $q))
            || str_contains($q, 'sumiraj uslove')) {
            if (str_contains($q, 'avans') && ! preg_match('/uslov|pla[cć]anj|ugovor/u', $q) && preg_match('/plan|predlo|raspored/u', $q)) {
                return 'avans_plan';
            }

            return 'contract_payment';
        }

        // Ugovori podizvođača / investitora bez „uslova plaćanja“ → project contracts, ne legal
        if (preg_match('/ugovor/u', $q) && preg_match('/podizvo[dđ]|investitor|administracij|1\.04/u', $q)) {
            return 'project_drive';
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

    private function isProjectDriveIntent(string $q): bool
    {
        // „drive“, „driva“, „drivea“, „drive-u“
        $mentionsDrive = preg_match('/\bdriv[aeiou]?\b|sa\s+driv|sa\s+drive|drive-u|drivea|projektn\w*\s+driv/u', $q) === 1;
        // dokument / dokumenta / dokumenata (srpski padeži)
        $mentionsDocs = preg_match('/\b(dokumen\w*|fajl\w*|pdf|ugovor\w*|indeksiran\w*)\b/u', $q) === 1;

        if ($mentionsDocs && $mentionsDrive) {
            return true;
        }

        if ($mentionsDrive && preg_match('/\b(projekt|folder|ugovor|podizvo|investitor)\b/u', $q)) {
            return true;
        }

        if (preg_match('/\b(1\.04|administracij)\b/u', $q)
            && preg_match('/\b(ugovor|podizvo|investitor|dokumen)\b/u', $q)) {
            return true;
        }

        return preg_match('/podizvo[dđ]a[cč].*dokumen|dokumen.*podizvo[dđ]a[cč]|skenir\w*\s+ugovor/u', $q) === 1;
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
            'project_drive' => $query."\nUgovor podizvođača. Ugovor investitora. 1.04 Ugovori. Administracija. Drive dokumentacija projekta. PDF DOCX.",
            'contract_payment' => $query."\nUslovi plaćanja ugovora investitora. Uslovi plaćanja ugovora podizvođača. Avans. Rok plaćanja.",
            'legal' => $query."\nZakon o planiranju i izgradnji. Ugovorne obaveze. Rokovi. Investitor. Podizvođač. Izvođač radova.",
            'tender' => $query."\nVrsta projekta. Način tenderisanja. Način obračuna.",
            'risk' => $query."\nRizik kašnjenje reklamacija ugovor dinamika finansijski organizacioni.",
            'normativi' => $query."\nGrađevinski normativi i standardi rada. Norme rada, materijala, mehanizacije i opis izvođenja.",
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
            'project_drive' => ['contracts', 'documents', 'site_reports'],
            'contract_payment' => ['contracts', 'documents'],
            'legal' => ['legal', 'web', 'contracts'],
            'tender' => ['tenders'],
            'dinamika' => ['documents'],
            'nabavka' => ['documents'],
            'comm_mail' => ['meetings'],
            'risk' => ['risks', 'documents', 'contracts', 'legal', 'meetings'],
            'normativi' => ['normativi'],
            'weather' => ['web'],
            default => [],
        };
    }

    private function adjustScore(float $score, string $collectionKey, string $text, string $intent, array $metadata = []): float
    {
        $lower = mb_strtolower($text);
        $source = mb_strtolower((string) ($metadata['source'] ?? ''));
        $drivePath = mb_strtolower((string) ($metadata['drive_path'] ?? ''));
        $title = mb_strtolower((string) ($metadata['title'] ?? ''));

        if ($intent === 'project_drive') {
            if ($collectionKey === 'contracts') {
                $score *= 2.2;
            }
            if ($collectionKey === 'documents' || $collectionKey === 'site_reports') {
                $score *= 1.5;
            }
            if ($source === 'drive') {
                $score *= 1.6;
            }
            if (str_contains($drivePath, 'ugovor') || str_contains($drivePath, 'podizvod') || str_contains($drivePath, 'porizvod') || str_contains($drivePath, 'investitor')) {
                $score *= 1.8;
            }
            if (str_contains($title, 'ugovor')) {
                $score *= 1.3;
            }
            if ($collectionKey === 'legal' || $collectionKey === 'web') {
                $score *= 0.05;
            }

            return $score;
        }

        if ($intent === 'contract_payment') {
            if ($collectionKey === 'contracts') {
                $score *= 1.9;
            }
            if ($source === 'drive') {
                $score *= 1.4;
            }
            if ($collectionKey === 'legal') {
                $score *= 0.45;
            }
            if ($collectionKey === 'web') {
                $score *= 0.4;
            }
            if (str_contains($lower, 'uslovi plaćanja') || str_contains($lower, 'uslovi placanja')) {
                $score *= 1.5;
            }
            if ($collectionKey === 'documents' || str_contains($lower, 'plan ugovaranja') || str_contains($lower, 'kooperant')) {
                $score *= 0.55;
            }
            if (! str_contains($lower, 'uslovi') && str_contains($lower, 'status: povezano')) {
                $score *= 0.4;
            }

            return $score;
        }

        if ($intent === 'legal') {
            if ($collectionKey === 'legal') {
                $score *= 1.4;
            }
            if ($collectionKey === 'contracts') {
                $score *= 1.1;
            }
            if ($collectionKey === 'web') {
                $score *= 1.25;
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
