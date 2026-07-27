<?php

namespace App\Services\Predmer;

use App\Services\AI\Chat\OllamaChatService;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;
use Illuminate\Support\Facades\Log;

class OllamaPredmerAiEnrichmentAgent implements PredmerAiEnrichmentAgent
{
    public function __construct(
        private readonly OllamaChatService $ollama,
        private readonly PredmerAiCatalogContext $catalog,
        private readonly PredmerAiEnrichmentValidator $validator,
        private readonly PredmerAiPromptLoader $promptLoader,
        private readonly PredmerPlaybookContext $playbook,
        private readonly NullPredmerAiEnrichmentAgent $fallback,
    ) {}

    /** @param array<string, mixed> $payload */
    public function enrich(array $payload): array
    {
        if (! config('predmer.ai.enabled', true) || config('predmer.ai.agent') === 'none') {
            return $this->fallback->enrich($payload);
        }

        $rows = $payload['rows'] ?? [];
        if (! is_array($rows) || $rows === []) {
            $payload['meta']['ai_agent'] = 'ollama';
            $payload['meta']['ai_status'] = 'empty';

            return $payload;
        }

        $candidates = [];
        foreach ($rows as $idx => $row) {
            if (($row['row_type'] ?? 'stavka') !== 'stavka') {
                continue;
            }
            if (($row['ai_status'] ?? 'pending') !== 'pending') {
                continue;
            }
            PredmerAiEnrichmentSupport::applyBaseFields($rows[$idx]);
            if (empty($rows[$idx]['tip_angazovanja'])) {
                $rows[$idx]['tip_angazovanja'] = PredmerAiEnrichmentSupport::inferTipAngazovanja($rows[$idx]);
            }
            $candidates[] = $idx;
        }

        $maxRows = (int) config('predmer.ai.max_rows', 150);
        $skippedOverLimit = 0;
        if (count($candidates) > $maxRows) {
            $skippedOverLimit = count($candidates) - $maxRows;
            $candidates = array_slice($candidates, 0, $maxRows);
        }

        $batchSize = max(1, (int) config('predmer.ai.batch_size', 8));
        $stats = ['ok' => 0, 'failed' => 0, 'skipped_over_limit' => $skippedOverLimit];
        $projectName = (string) ($payload['meta']['project_name'] ?? '');

        foreach (array_chunk($candidates, $batchSize) as $batchIndices) {
            $grupaIds = [];
            foreach ($batchIndices as $idx) {
                $gid = (int) ($rows[$idx]['grupa_radova_id'] ?? 0);
                if ($gid > 0) {
                    $grupaIds[] = $gid;
                }
            }
            $catalog = $this->catalog->forGrupaIds($grupaIds);

            try {
                $results = $this->callLlm($batchIndices, $rows, $catalog, $projectName);
            } catch (\Throwable $e) {
                Log::warning('Predmer Ollama batch failed', [
                    'message' => $e->getMessage(),
                    'indices' => $batchIndices,
                ]);
                foreach ($batchIndices as $idx) {
                    $rows[$idx]['ai_status'] = 'failed';
                    $rows[$idx]['ai_note'] = mb_substr($e->getMessage(), 0, 300);
                    $stats['failed']++;
                }
                continue;
            }

            foreach ($batchIndices as $idx) {
                $aiItem = $results[$idx] ?? null;
                if (! is_array($aiItem)) {
                    $rows[$idx]['ai_status'] = 'failed';
                    $rows[$idx]['ai_note'] = 'Nema AI odgovora za red';
                    $stats['failed']++;
                    continue;
                }

                $validated = $this->validator->validateRow($aiItem, $rows[$idx]);
                $rows[$idx] = array_merge($rows[$idx], array_filter([
                    'tip_angazovanja' => $validated['tip_angazovanja'],
                    'napomene' => $validated['napomene'] !== '' ? $validated['napomene'] : null,
                    'faza_podugovaranja' => $validated['faza_podugovaranja'],
                    'grupa_radova_id' => $validated['grupa_radova_id'] ?? $rows[$idx]['grupa_radova_id'] ?? null,
                    'vrsta_radova_id' => $validated['vrsta_radova_id'],
                    'pozicija_radova_id' => $validated['pozicija_radova_id'],
                    'ai_predlog_nova_kategorija' => $validated['ai_predlog_nova_kategorija'],
                    'ai_confidence' => $validated['ai_confidence'],
                ], fn ($v) => $v !== null));

                $rows[$idx]['ai_status'] = 'ok';
                $stats['ok']++;
            }
        }

        // Redovi van limita / nisu stavke
        foreach ($rows as $idx => &$row) {
            if (($row['ai_status'] ?? '') === 'pending') {
                PredmerAiEnrichmentSupport::applyBaseFields($row);
                if (empty($row['tip_angazovanja'])) {
                    $row['tip_angazovanja'] = PredmerAiEnrichmentSupport::inferTipAngazovanja($row);
                }
                $row['ai_status'] = $skippedOverLimit > 0 ? 'skipped_limit' : 'skipped_no_stavka';
            }
        }
        unset($row);

        $payload['rows'] = $rows;
        $payload['meta']['ai_agent'] = 'ollama';
        $payload['meta']['ai_model'] = config('predmer.ai.model');
        $payload['meta']['ai_stats'] = $stats;

        return $payload;
    }

    /**
     * @param  list<int>  $batchIndices
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $catalog
     * @return array<int, array<string, mixed>>
     */
    private function callLlm(array $batchIndices, array $rows, array $catalog, string $projectName): array
    {
        $items = [];
        foreach ($batchIndices as $idx) {
            $row = $rows[$idx];
            $items[] = [
                'idx' => $idx,
                'grupa_radova_id' => $row['grupa_radova_id'] ?? null,
                'grupa_radova' => $row['grupa_radova'] ?? null,
                'sifra' => $row['sifra'] ?? null,
                'opis_aktivnosti' => $row['opis_aktivnosti'] ?? '',
                'jedinica_mere' => $row['jedinica_mere'] ?? null,
                'kolicina_status' => $row['kolicina_status'] ?? null,
            ];
        }

        $batchRows = [];
        foreach ($batchIndices as $idx) {
            $batchRows[] = $rows[$idx];
        }

        $system = $this->promptLoader->enrichmentSystemPrompt();
        $playbook = $this->playbook->contextForBatch(
            $batchRows,
            (int) config('predmer.playbook.max_context_chars', 4000)
        );
        if ($playbook !== '') {
            $system .= "\n\n---\n\n".$playbook;
        }

        $user = json_encode([
            'project' => $projectName,
            'catalog' => $catalog,
            'stavke' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $timeout = (int) config('predmer.ai.timeout', 120);
        $model = (string) config('predmer.ai.model');

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], $model, $timeout);

        $parsed = $this->parseJsonResponse($raw);
        $out = [];
        foreach (($parsed['results'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $idx = (int) ($item['idx'] ?? -1);
            if ($idx >= 0) {
                $out[$idx] = $item;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonResponse(string $raw): array
    {
        $raw = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/u', $raw, $m)) {
            $raw = trim($m[1]);
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new \RuntimeException('Ollama nije vratio validan JSON: '.mb_substr($raw, 0, 200));
    }
}
