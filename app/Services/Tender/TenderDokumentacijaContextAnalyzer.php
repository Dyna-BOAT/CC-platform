<?php

namespace App\Services\Tender;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Models\TenderDokumentacijaAnalizaChecklistItem;
use App\Models\TenderDokumentacijaAnalizaFinding;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Drive\Extractors\DocxTextExtractor;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Drive\Extractors\PlainTextExtractor;
use App\Services\AI\Drive\Extractors\SpreadsheetTextExtractor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TenderDokumentacijaContextAnalyzer
{
    private const EXCERPT_CHARS = 2500;

    private const MAX_CONTEXT_CHARS = 14000;

    public function __construct(
        private readonly TenderStorage $storage,
        private readonly SpreadsheetTextExtractor $spreadsheet,
        private readonly PdfTextExtractor $pdf,
        private readonly DocxTextExtractor $docx,
        private readonly PlainTextExtractor $plain,
        private readonly OllamaChatService $ollama,
        private readonly TenderDokumentacijaQdrantIndexer $qdrantIndexer,
        private readonly \App\Services\AI\Chat\TenderRagRetriever $tenderRag,
    ) {}

    /**
     * Extract context from selected sources, persist excerpts, run Ollama → findings/checklist.
     */
    public function analyze(TenderDokumentacijaAnaliza $analiza): void
    {
        $tender = $analiza->tender ?? Tender::query()->find($analiza->tender_id);
        $sources = $analiza->selected_sources ?? [];
        $extractedBlocks = [];
        $updatedSources = [];

        foreach ($sources as $index => $source) {
            $path = (string) ($source['path'] ?? '');
            $name = (string) ($source['name'] ?? basename($path));
            $ext = strtolower((string) ($source['extension'] ?? pathinfo($path, PATHINFO_EXTENSION)));
            $sheets = isset($source['sheets']) && is_array($source['sheets']) ? $source['sheets'] : null;

            $entry = $source;
            $local = null;

            try {
                if ($path === '') {
                    throw new \RuntimeException('Prazna putanja.');
                }
                $local = $this->storage->downloadToTempFile($path);
                $text = $this->extractLocal($local, $ext, $sheets);
                $text = trim(preg_replace("/[ \t]+/u", ' ', $text) ?? $text);
                $text = trim(preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text);

                // Ograniči po fajlu da ogromni predmeri ne sruše memoriju/prompt
                $forAi = $text;
                if (mb_strlen($forAi) > 6000) {
                    $forAi = mb_substr($forAi, 0, 6000)."\n\n[… skraćeno za AI …]";
                }

                $entry['extract_ok'] = true;
                $entry['char_count'] = mb_strlen($text);
                $entry['excerpt'] = Str::limit($text, self::EXCERPT_CHARS, '…');
                $entry['extract_error'] = null;

                // Qdrant indeks (puni tekst) — za agente / RAG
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
                    $extractedBlocks[] = "=== DOKUMENT: {$label} ===\n".$forAi;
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
            } finally {
                if (is_string($local) && is_file($local)) {
                    @unlink($local);
                }
            }

            $updatedSources[$index] = $entry;

            // Sačuvaj napredak posle svakog fajla (vidljivo u tabu Kontekst)
            $merged = $sources;
            foreach ($updatedSources as $i => $u) {
                $merged[$i] = $u;
            }
            $analiza->update(['selected_sources' => array_values($merged)]);
        }

        $analiza->update(['selected_sources' => array_values($updatedSources)]);

        // Obriši stare AI/sistem findings pre novog run-a (idempotent re-run)
        TenderDokumentacijaAnalizaFinding::query()
            ->where('analiza_id', $analiza->id)
            ->delete();

        $okCount = collect($updatedSources)->where('extract_ok', true)->count();
        $failCount = collect($updatedSources)->where('extract_ok', false)->count();

        if ($okCount === 0) {
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => 'high',
                'category' => 'extract',
                'title' => 'Nije pročitan nijedan dokument',
                'reason' => 'Extract teksta nije uspeo ni za jedan izabrani fajl. Proveri Drive pristup i tipove fajlova.',
                'source_quote' => null,
                'suggestion' => 'Ponovo pokreni analizu ili izaberi PDF/DOCX/XLSX sa čitljivim tekstom.',
                'sort_order' => 1,
            ]);

            return;
        }

        if ($failCount > 0) {
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => 'medium',
                'category' => 'extract',
                'title' => "Deo dokumenata nije pročitan ({$failCount})",
                'reason' => collect($updatedSources)
                    ->filter(fn ($s) => empty($s['extract_ok']))
                    ->map(fn ($s) => ($s['name'] ?? '?').': '.($s['extract_error'] ?? 'greška'))
                    ->implode('; '),
                'suggestion' => 'Proveri problematične fajlove; analiza nastavlja sa uspešno pročitanim.',
                'sort_order' => 1,
            ]);
        }

        $combined = implode("\n\n", $extractedBlocks);
        if (mb_strlen($combined) > self::MAX_CONTEXT_CHARS) {
            $combined = mb_substr($combined, 0, self::MAX_CONTEXT_CHARS)."\n\n[… kontekst skraćen …]";
        }

        // Dopuni kontekst iz Qdrant RAG (tehnička dokumentacija / predmer)
        if ($tender) {
            try {
                $hits = $this->tenderRag->retrieve(
                    $tender,
                    'tehnički opis predmer predračun uslovi garancije penali rokovi obavezna dokumentacija neslaganja',
                    10,
                    (int) $analiza->id,
                );
                $ragContext = $this->tenderRag->buildContext($hits, 8000);
                if ($ragContext !== '') {
                    $combined = "=== QDRANT RAG (relevantni delovi) ===\n".$ragContext
                        ."\n\n=== EXTRACT IZVODI ===\n".$combined;
                    if (mb_strlen($combined) > self::MAX_CONTEXT_CHARS + 4000) {
                        $combined = mb_substr($combined, 0, self::MAX_CONTEXT_CHARS + 4000)."\n\n[… skraćeno …]";
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Tender analiza: RAG retrieve failed', [
                    'analiza_id' => $analiza->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->runOllamaAnalysis($analiza, $tender, $combined, $updatedSources);
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     */
    private function runOllamaAnalysis(
        TenderDokumentacijaAnaliza $analiza,
        ?Tender $tender,
        string $context,
        array $sources,
    ): void {
        $tenderName = $tender?->name ?? ('#'.$analiza->tender_id);
        $sourceList = collect($sources)
            ->filter(fn ($s) => ! empty($s['extract_ok']))
            ->map(function ($s) {
                $n = $s['name'] ?? 'fajl';
                if (! empty($s['sheets']) && is_array($s['sheets'])) {
                    $n .= ' ['.implode(', ', $s['sheets']).']';
                }

                return $n.' ('.$s['char_count'].' znakova)';
            })
            ->implode('; ');

        $system = <<<'SYS'
Ti si asistent za tendersku dokumentaciju u građevinskoj firmi (Structura).
Analiziraš tekst dokumentacije i tražiš šta je SPORNO ili rizično za predmer/predračun/ponudu.
Odgovori ISKLJUČIVO validnim JSON objektom (bez markdown ograde), format:

{
  "summary": "2-4 rečenice sažetka konteksta",
  "findings": [
    {
      "severity": "high|medium|low",
      "category": "rok|garancija|penal|predmer|tehnicki_opis|dokumentacija|cena|ostalo",
      "title": "kratak naslov",
      "reason": "zašto je sporno",
      "source_quote": "kratak citat iz dokumenta ili null",
      "suggestion": "šta tim treba da uradi"
    }
  ],
  "checklist_suggestions": [
    { "code": "snake_case", "label": "konkretna stavka ček-liste za ovaj tender" }
  ]
}

Pravila:
- Ne izmišljaj brojke koje nisu u tekstu.
- Ako nema jasnih problema, findings može biti kratak niz sa low severity napomenama.
- checklist_suggestions: samo dodatne, specifične stavke (ne ponavljaj generičke).
- Piši na srpskom (latinica).
SYS;

        $user = "Tender: {$tenderName}\nIzvori: {$sourceList}\n\nKONTEKST DOKUMENATA:\n{$context}";

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ]);
            $parsed = $this->parseJsonResponse($raw);
        } catch (\Throwable $e) {
            Log::error('Tender analiza Ollama failed', [
                'analiza_id' => $analiza->id,
                'error' => $e->getMessage(),
            ]);
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => 'medium',
                'category' => 'ai',
                'title' => 'Kontekst je pročitan, AI analiza nije uspela',
                'reason' => $e->getMessage(),
                'source_quote' => Str::limit($context, 400, '…'),
                'suggestion' => 'Pregledaj tab Kontekst ručno. Proveri da li Ollama radi, pa ponovo pokreni analizu.',
                'sort_order' => 50,
            ]);

            return;
        }

        $sort = 10;
        $summary = trim((string) ($parsed['summary'] ?? ''));
        if ($summary !== '') {
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => 'low',
                'category' => 'kontekst',
                'title' => 'Sažetak konteksta',
                'reason' => $summary,
                'source_quote' => null,
                'suggestion' => 'Detalje vidi u tabu Kontekst i ostalim spornim stavkama.',
                'sort_order' => $sort++,
            ]);
        }

        foreach (($parsed['findings'] ?? []) as $finding) {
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
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => $sev,
                'category' => Str::limit((string) ($finding['category'] ?? 'ostalo'), 64, ''),
                'title' => Str::limit($title, 255, ''),
                'reason' => $finding['reason'] ?? null,
                'source_quote' => $finding['source_quote'] ?? null,
                'suggestion' => $finding['suggestion'] ?? null,
                'sort_order' => $sort++,
            ]);
        }

        $existingCodes = TenderDokumentacijaAnalizaChecklistItem::query()
            ->where('analiza_id', $analiza->id)
            ->pluck('code')
            ->filter()
            ->map(fn ($c) => (string) $c)
            ->all();

        $order = (int) TenderDokumentacijaAnalizaChecklistItem::query()
            ->where('analiza_id', $analiza->id)
            ->max('sort_order') + 1;

        foreach (($parsed['checklist_suggestions'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $code = Str::snake(Str::limit((string) ($item['code'] ?? Str::slug($label, '_')), 60, ''));
            if ($code === '' || in_array($code, $existingCodes, true)) {
                $code = 'ai_'.$order.'_'.Str::random(4);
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
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $raw, $m)) {
            $raw = $m[1];
        }
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $raw = substr($raw, $start, $end - $start + 1);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('AI odgovor nije validan JSON.');
        }

        return $decoded;
    }
}
