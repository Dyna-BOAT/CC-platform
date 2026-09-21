<?php

namespace App\Services\Tender;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Models\TenderDokumentacijaAnalizaChecklistItem;
use App\Models\TenderDokumentacijaAnalizaFinding;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Chat\TenderRagRetriever;
use App\Services\AI\Drive\Extractors\DocxTextExtractor;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Drive\Extractors\PlainTextExtractor;
use App\Services\AI\Drive\Extractors\SpreadsheetTextExtractor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TenderDokumentacijaContextAnalyzer
{
    private const EXCERPT_CHARS = 2500;

    private const GROUP_CONTEXT_CHARS = 10000;

    private const PROJECT_CONTEXT_CHARS = 12000;

    public function __construct(
        private readonly TenderStorage $storage,
        private readonly SpreadsheetTextExtractor $spreadsheet,
        private readonly PdfTextExtractor $pdf,
        private readonly DocxTextExtractor $docx,
        private readonly PlainTextExtractor $plain,
        private readonly OllamaChatService $ollama,
        private readonly TenderDokumentacijaQdrantIndexer $qdrantIndexer,
        private readonly TenderRagRetriever $tenderRag,
        private readonly TenderWorkGroupMapper $workGroups,
        private readonly TenderDokumentacijaPositionComparer $positionComparer,
    ) {}

    /**
     * Extract → Qdrant → analiza po grupama radova → rollup celog projekta.
     */
    public function analyze(TenderDokumentacijaAnaliza $analiza): void
    {
        $tender = $analiza->tender ?? Tender::query()->with('project')->find($analiza->tender_id);
        $sources = $analiza->selected_sources ?? [];
        $updatedSources = [];
        /** @var array<string, array{code: string, label: string, blocks: list<string>, sources: list<string>}> $byGroup */
        $byGroup = [];
        /** @var array<string, string> $localByPath */
        $localByPath = [];

        foreach ($sources as $index => $source) {
            $path = (string) ($source['path'] ?? '');
            $name = (string) ($source['name'] ?? basename($path));
            $ext = strtolower((string) ($source['extension'] ?? pathinfo($path, PATHINFO_EXTENSION)));
            $sheets = isset($source['sheets']) && is_array($source['sheets']) ? $source['sheets'] : null;
            $group = $this->workGroups->resolve($name, $sheets);

            $entry = $source;
            $entry['work_group'] = $group['code'];
            $entry['work_group_label'] = $group['label'];
            $local = null;

            try {
                if ($path === '') {
                    throw new \RuntimeException('Prazna putanja.');
                }
                $local = $this->storage->downloadToTempFile($path);
                $localByPath[$path] = $local;
                $text = $this->extractLocal($local, $ext, $sheets);
                $text = trim(preg_replace("/[ \t]+/u", ' ', $text) ?? $text);
                $text = trim(preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text);

                $forAi = $text;
                if (mb_strlen($forAi) > 5000) {
                    $forAi = mb_substr($forAi, 0, 5000)."\n\n[… skraćeno za AI …]";
                }

                $entry['extract_ok'] = true;
                $entry['char_count'] = mb_strlen($text);
                $entry['excerpt'] = Str::limit($text, self::EXCERPT_CHARS, '…');
                $entry['extract_error'] = null;

                if ($tender && $text !== '') {
                    $indexResult = $this->qdrantIndexer->indexExtractedSource(
                        $analiza,
                        $tender,
                        $path,
                        $name,
                        $text,
                        $sheets,
                        $ext,
                    );
                    $entry['qdrant_ok'] = (bool) ($indexResult['ok'] ?? false);
                    $entry['qdrant_document_id'] = $indexResult['document_id'] ?? null;
                    $entry['qdrant_chunks'] = $indexResult['chunks'] ?? null;
                    $entry['qdrant_error'] = $indexResult['error'] ?? null;
                }

                if ($forAi !== '') {
                    $label = $name;
                    if ($sheets) {
                        $label .= ' ['.implode(', ', $sheets).']';
                    }
                    $code = $group['code'];
                    if (! isset($byGroup[$code])) {
                        $byGroup[$code] = [
                            'code' => $code,
                            'label' => $group['label'],
                            'blocks' => [],
                            'sources' => [],
                        ];
                    }
                    $byGroup[$code]['blocks'][] = "=== DOKUMENT: {$label} ===\n".$forAi;
                    $byGroup[$code]['sources'][] = $label;
                }
            } catch (\Throwable $e) {
                Log::warning('Tender analiza: extract failed', [
                    'analiza_id' => $analiza->id,
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
                $entry['extract_ok'] = false;
                $entry['char_count'] = 0;
                $entry['excerpt'] = null;
                $entry['extract_error'] = $e->getMessage();
            }

            $updatedSources[$index] = $entry;
            $merged = $sources;
            foreach ($updatedSources as $i => $u) {
                $merged[$i] = $u;
            }
            $analiza->update(['selected_sources' => array_values($merged)]);
        }

        $analiza->update(['selected_sources' => array_values($updatedSources)]);

        try {
            $comparison = $this->positionComparer->compare(array_values($updatedSources), $localByPath);
            $analiza->position_comparison = $comparison;
            if (Schema::hasColumn('tender_dokumentacija_analizas', 'position_comparison')) {
                $analiza->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Tender analiza: position comparison failed', [
                'analiza_id' => $analiza->id,
                'error' => $e->getMessage(),
            ]);
            if (Schema::hasColumn('tender_dokumentacija_analizas', 'position_comparison')) {
                $analiza->update([
                    'position_comparison' => [
                        'ok' => false,
                        'message' => 'Poređenje pozicija nije uspelo: '.$e->getMessage(),
                        'rows' => [],
                        'counts' => [],
                    ],
                ]);
            }
        } finally {
            foreach ($localByPath as $tmp) {
                if (is_string($tmp) && is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        TenderDokumentacijaAnalizaFinding::query()->where('analiza_id', $analiza->id)->delete();

        $okCount = collect($updatedSources)->where('extract_ok', true)->count();
        if ($okCount === 0) {
            $this->storeFinding($analiza, [
                'severity' => 'high',
                'category' => 'extract',
                'work_group' => 'projekat',
                'title' => 'Nije pročitan nijedan dokument',
                'reason' => 'Extract teksta nije uspeo ni za jedan izabrani fajl.',
                'suggestion' => 'Ponovo pokreni analizu ili izaberi čitljive PDF/XLSX fajlove.',
            ], 1);

            return;
        }

        $failCount = collect($updatedSources)->where('extract_ok', false)->count();
        if ($failCount > 0) {
            $this->storeFinding($analiza, [
                'severity' => 'medium',
                'category' => 'extract',
                'work_group' => 'projekat',
                'title' => "Deo dokumenata nije pročitan ({$failCount})",
                'reason' => collect($updatedSources)
                    ->filter(fn ($s) => empty($s['extract_ok']))
                    ->map(fn ($s) => ($s['name'] ?? '?').': '.($s['extract_error'] ?? 'greška'))
                    ->implode('; '),
                'suggestion' => 'Proveri problematične fajlove; nastavlja se sa uspešnim.',
            ], 2);
        }

        $cmp = $analiza->position_comparison ?? [];
        if (is_array($cmp) && ($cmp['message'] ?? '') !== '') {
            $counts = is_array($cmp['counts'] ?? null) ? $cmp['counts'] : [];
            $hasDiff = ((int) ($counts['unique_b'] ?? 0))
                + ((int) ($counts['unique_a'] ?? 0))
                + ((int) ($counts['opis_changed'] ?? 0))
                + ((int) ($counts['cena_diff'] ?? 0))
                + ((int) ($counts['isporuka_diff'] ?? 0)) > 0;
            $this->storeFinding($analiza, [
                'severity' => $hasDiff ? 'medium' : 'low',
                'category' => 'poredjenje',
                'work_group' => 'projekat',
                'title' => ! empty($cmp['ok']) ? 'Poređenje pozicija' : 'Poređenje pozicija nije urađeno',
                'reason' => (string) $cmp['message'],
                'suggestion' => 'Otvori tab Poređenje: nove pozicije, izmenjen opis (crveno), Δ cena i Δ isporuka.',
            ], 3);
        }

        $sort = 10;
        $groupSummaries = [];

        // —— Prolaz A: po grupi radova ——
        foreach ($byGroup as $group) {
            $context = implode("\n\n", $group['blocks']);
            if (mb_strlen($context) > self::GROUP_CONTEXT_CHARS) {
                $context = mb_substr($context, 0, self::GROUP_CONTEXT_CHARS)."\n\n[… skraćeno …]";
            }

            if ($tender) {
                $ragQuery = $group['label'].' predmer količine tehnički opis uslovi neslaganja '.$group['code'];
                try {
                    $hits = $this->tenderRag->retrieve($tender, $ragQuery, 8, (int) $analiza->id);
                    $rag = $this->tenderRag->buildContext($hits, 5000);
                    if ($rag !== '') {
                        $context = "=== QDRANT RAG ({$group['code']}) ===\n".$rag."\n\n=== EXTRACT ===\n".$context;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Tender group RAG failed', ['group' => $group['code'], 'error' => $e->getMessage()]);
                }
            }

            $parsed = $this->askOllamaGroup($analiza, $tender, $group, $context);
            if ($parsed === null) {
                continue;
            }

            $summary = trim((string) ($parsed['summary'] ?? ''));
            if ($summary !== '') {
                $groupSummaries[] = $group['code'].' ('.$group['label'].'): '.$summary;
                $this->storeFinding($analiza, [
                    'severity' => 'low',
                    'category' => 'sažetak_grupe',
                    'work_group' => $group['code'],
                    'title' => 'Sažetak — '.$group['label'],
                    'reason' => $summary,
                    'suggestion' => 'Detaljne stavke grupe vidi ispod.',
                ], $sort++);
            }

            $sort = $this->persistFindings($analiza, $parsed['findings'] ?? [], $group['code'], $sort);
            $this->persistChecklist($analiza, $parsed['checklist_suggestions'] ?? [], $group['code']);
        }

        // —— Prolaz B: ceo projekat ——
        if ($tender && $groupSummaries !== []) {
            $projectContext = "SAŽECI PO GRUPAMA:\n- ".implode("\n- ", $groupSummaries);
            try {
                $hits = $this->tenderRag->retrieve(
                    $tender,
                    'opšti uslovi tehnički opis rekapitulacija garancije penali rokovi usklađenost grupa radova',
                    10,
                    (int) $analiza->id,
                );
                $rag = $this->tenderRag->buildContext($hits, 6000);
                if ($rag !== '') {
                    $projectContext .= "\n\n=== QDRANT (projekat) ===\n".$rag;
                }
            } catch (\Throwable) {
                // ignore
            }

            if (mb_strlen($projectContext) > self::PROJECT_CONTEXT_CHARS) {
                $projectContext = mb_substr($projectContext, 0, self::PROJECT_CONTEXT_CHARS);
            }

            $parsed = $this->askOllamaProject($analiza, $tender, $projectContext, array_keys($byGroup));
            if ($parsed !== null) {
                $summary = trim((string) ($parsed['summary'] ?? ''));
                if ($summary !== '') {
                    $this->storeFinding($analiza, [
                        'severity' => 'low',
                        'category' => 'sažetak_projekta',
                        'work_group' => 'projekat',
                        'title' => 'Sažetak celog projekta / tendera',
                        'reason' => $summary,
                        'suggestion' => 'Pogledaj međugrupne konflikte i ček-listu projekta.',
                    ], $sort++);
                }
                $sort = $this->persistFindings($analiza, $parsed['findings'] ?? [], 'projekat', $sort);
                $this->persistChecklist($analiza, $parsed['checklist_suggestions'] ?? [], 'projekat');
            }
        }
    }

    /**
     * @param  array{code: string, label: string, sources: list<string>}  $group
     * @return array<string, mixed>|null
     */
    private function askOllamaGroup(
        TenderDokumentacijaAnaliza $analiza,
        ?Tender $tender,
        array $group,
        string $context,
    ): ?array {
        $tenderName = $tender?->name ?? ('#'.$analiza->tender_id);
        $system = <<<'SYS'
Ti si asistent za proveru usklađenosti predmera/predračuna sa tehničkom dokumentacijom (grupa radova).
Fokus: količine, JM, opis stavki, da li odgovaraju tehničkom opisu / uslovima; šta fali ili je sporno.
Odgovori ISKLJUČIVO JSON (bez markdown):

{
  "summary": "2-3 rečenice za ovu grupu",
  "findings": [
    {
      "severity": "high|medium|low",
      "category": "kolicina|jm|opis|fali_stavka|tehnicki_opis|uslov|ostalo",
      "title": "kratak naslov",
      "reason": "zašto",
      "source_quote": "citat ili null",
      "suggestion": "akcija"
    }
  ],
  "checklist_suggestions": [
    { "code": "snake_case", "label": "stavka ček-liste za ovu grupu" }
  ]
}

Ne izmišljaj brojke. Piši srpski (latinica).
SYS;

        $user = "Tender: {$tenderName}\nGrupa: {$group['code']} — {$group['label']}\nIzvori: "
            .implode('; ', $group['sources'])
            ."\n\nKONTEKST:\n{$context}";

        return $this->callOllamaJson($analiza, $system, $user, $group['code']);
    }

    /**
     * @param  list<string>  $groupCodes
     * @return array<string, mixed>|null
     */
    private function askOllamaProject(
        TenderDokumentacijaAnaliza $analiza,
        Tender $tender,
        string $context,
        array $groupCodes,
    ): ?array {
        $system = <<<'SYS'
Ti si asistent koji SAGLEDAVA CEO građevinski tender/projekat posle analize po grupama radova.
Traži: konflikte među grupama, rupe u pokrivenosti, uticaj na predračun (garancije, penali, rokovi),
da li je celina usklađena (predmer ↔ opšti uslovi / tehnički opis).
Odgovori ISKLJUČIVO JSON:

{
  "summary": "3-5 rečenica za ceo projekat",
  "findings": [
    {
      "severity": "high|medium|low",
      "category": "medjugrupni|projekat|predracun|rok|garancija|pokrice|ostalo",
      "title": "kratak naslov",
      "reason": "zašto",
      "source_quote": "citat ili null",
      "suggestion": "akcija"
    }
  ],
  "checklist_suggestions": [
    { "code": "snake_case", "label": "stavka ček-liste za ceo projekat" }
  ]
}

Ne izmišljaj brojke. Srpski (latinica).
SYS;

        $user = 'Tender: '.$tender->name."\nAnalizirane grupe: ".implode(', ', $groupCodes)."\n\n{$context}";

        return $this->callOllamaJson($analiza, $system, $user, 'projekat');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function callOllamaJson(
        TenderDokumentacijaAnaliza $analiza,
        string $system,
        string $user,
        string $workGroup,
    ): ?array {
        $chatOpts = [
            'format' => 'json',
            'temperature' => 0.1,
            'num_predict' => 2048,
            'max_context_chars' => 14000,
        ];

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], null, null, $chatOpts);

            try {
                return $this->parseJsonResponse($raw);
            } catch (\Throwable $parseError) {
                // Drugi pokušaj: kraći prompt, strogo samo JSON
                Log::warning('Tender analiza JSON parse fail — retry', [
                    'analiza_id' => $analiza->id,
                    'work_group' => $workGroup,
                    'raw_preview' => mb_substr($raw, 0, 400),
                ]);

                $retryUser = "Prethodni odgovor NIJE bio validan JSON.\n"
                    ."Vrati SAMO JSON objekat sa ključevima: summary, findings, checklist_suggestions.\n"
                    ."Bez markdowna, bez objašnjenja.\n\n"
                    ."Grupa/opseg: {$workGroup}\n\n"
                    .mb_substr($user, 0, 8000);

                $raw2 = $this->ollama->chat([
                    ['role' => 'system', 'content' => 'Odgovori isključivo validnim JSON objektom. Bez teksta van JSON-a.'],
                    ['role' => 'user', 'content' => $retryUser],
                ], null, null, $chatOpts);

                return $this->parseJsonResponse($raw2);
            }
        } catch (\Throwable $e) {
            Log::error('Tender analiza Ollama failed', [
                'analiza_id' => $analiza->id,
                'work_group' => $workGroup,
                'error' => $e->getMessage(),
            ]);
            $this->storeFinding($analiza, [
                'severity' => 'medium',
                'category' => 'ai',
                'work_group' => $workGroup,
                'title' => 'AI analiza nije uspela ('.$workGroup.')',
                'reason' => $e->getMessage(),
                'suggestion' => 'Proveri Ollama (llama3.1:8b), pa Ponovi extract + AI.',
            ], 900);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeFinding(TenderDokumentacijaAnaliza $analiza, array $data, int $sort): void
    {
        TenderDokumentacijaAnalizaFinding::query()->create([
            'analiza_id' => $analiza->id,
            'severity' => $data['severity'] ?? 'medium',
            'category' => Str::limit((string) ($data['category'] ?? 'ostalo'), 64, ''),
            'work_group' => $data['work_group'] ?? null,
            'title' => Str::limit((string) ($data['title'] ?? 'Nalaz'), 255, ''),
            'reason' => $data['reason'] ?? null,
            'source_quote' => $data['source_quote'] ?? null,
            'suggestion' => $data['suggestion'] ?? null,
            'sort_order' => $sort,
        ]);
    }

    /**
     * @param  list<mixed>  $findings
     */
    private function persistFindings(
        TenderDokumentacijaAnaliza $analiza,
        array $findings,
        string $workGroup,
        int $sort,
    ): int {
        foreach ($findings as $finding) {
            if (! is_array($finding)) {
                continue;
            }
            $title = trim((string) ($finding['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $sev = strtolower((string) ($finding['severity'] ?? 'medium'));
            if (! in_array($sev, ['low', 'medium', 'high'], true)) {
                $sev = 'medium';
            }
            $this->storeFinding($analiza, [
                'severity' => $sev,
                'category' => $finding['category'] ?? 'ostalo',
                'work_group' => $workGroup,
                'title' => $title,
                'reason' => $finding['reason'] ?? null,
                'source_quote' => $finding['source_quote'] ?? null,
                'suggestion' => $finding['suggestion'] ?? null,
            ], $sort++);
        }

        return $sort;
    }

    /**
     * @param  list<mixed>  $items
     */
    private function persistChecklist(
        TenderDokumentacijaAnaliza $analiza,
        array $items,
        string $workGroup,
    ): void {
        $existingCodes = TenderDokumentacijaAnalizaChecklistItem::query()
            ->where('analiza_id', $analiza->id)
            ->pluck('code')
            ->filter()
            ->map(fn ($c) => (string) $c)
            ->all();

        $order = (int) TenderDokumentacijaAnalizaChecklistItem::query()
            ->where('analiza_id', $analiza->id)
            ->max('sort_order') + 1;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            if (! str_starts_with($label, '[')) {
                $label = '['.$workGroup.'] '.$label;
            }
            $code = Str::snake(Str::limit((string) ($item['code'] ?? $workGroup.'_'.Str::slug($label, '_')), 60, ''));
            if ($code === '' || in_array($code, $existingCodes, true)) {
                $code = 'ai_'.$workGroup.'_'.$order.'_'.Str::random(3);
            }
            TenderDokumentacijaAnalizaChecklistItem::query()->create([
                'analiza_id' => $analiza->id,
                'code' => $code,
                'label' => Str::limit($label, 500, ''),
                'is_checked' => false,
                'is_ai_suggested' => true,
                'sort_order' => $order++,
            ]);
            $existingCodes[] = $code;
        }
    }

    /**
     * @param  list<string>|null  $onlySheets
     */
    private function extractLocal(string $path, string $extension, ?array $onlySheets): string
    {
        if ($this->spreadsheet->supports($extension)) {
            return $this->spreadsheet->extract($path, $onlySheets);
        }
        if ($this->pdf->supports($extension)) {
            return $this->pdf->extract($path);
        }
        if ($this->docx->supports($extension)) {
            return $this->docx->extract($path);
        }
        if ($this->plain->supports($extension)) {
            return $this->plain->extract($path);
        }

        throw new \RuntimeException('Nepodržan tip fajla: .'.$extension);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonResponse(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            throw new \RuntimeException('AI odgovor je prazan.');
        }

        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/u', $raw, $m)) {
            $raw = trim($m[1]);
        }

        $candidates = [$raw];
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidates[] = substr($raw, $start, $end - $start + 1);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode($candidate, true);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Česti problemi sa 8B modelom: trailing comma, pametni navodnici
            $repaired = $candidate;
            $repaired = str_replace(["\u{201C}", "\u{201D}", "\u{2018}", "\u{2019}"], ['"', '"', "'", "'"], $repaired);
            $repaired = preg_replace('/,\s*([}\]])/u', '$1', $repaired) ?? $repaired;
            $decoded = json_decode($repaired, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new \RuntimeException(
            'AI odgovor nije validan JSON: '.mb_substr(preg_replace('/\s+/u', ' ', $raw) ?? $raw, 0, 180)
        );
    }
}
