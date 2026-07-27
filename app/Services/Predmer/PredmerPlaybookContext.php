<?php

namespace App\Services\Predmer;

use Illuminate\Support\Facades\File;

/**
 * Kontekst iz playbook markdown fajlova (lokalno) ili Qdrant (buduće).
 * Agent-agnostičan — isti izvor za Ollama i druge agente.
 */
class PredmerPlaybookContext
{
    /**
     * @param  list<array<string, mixed>>  $batchRows
     */
    public function contextForBatch(array $batchRows, int $maxChars = 4000): string
    {
        if (! config('predmer.playbook.enabled', true)) {
            return '';
        }

        if (config('predmer.playbook.rag_enabled', false)) {
            // Hook za budući Qdrant retrieval — za sada fallback na fajlove.
            $rag = $this->contextFromQdrant($batchRows, $maxChars);
            if ($rag !== '') {
                return $rag;
            }
        }

        return $this->contextFromLocalFiles($batchRows, $maxChars);
    }

    /**
     * @param  list<array<string, mixed>>  $batchRows
     */
    private function contextFromLocalFiles(array $batchRows, int $maxChars): string
    {
        $dir = (string) config('predmer.playbook.path', resource_path('ai/predmer-playbook'));
        if (! is_dir($dir)) {
            return '';
        }

        $keywords = $this->collectKeywords($batchRows);
        $chunks = [];

        foreach (File::files($dir) as $file) {
            if (! in_array(strtolower($file->getExtension()), ['md', 'txt'], true)) {
                continue;
            }
            $raw = (string) File::get($file->getPathname());
            $score = $this->scoreFile($raw, $file->getFilename(), $keywords);
            if ($score <= 0) {
                continue;
            }
            $body = $this->stripFrontmatter($raw);
            $chunks[] = ['score' => $score, 'text' => trim($body)];
        }

        if ($chunks === []) {
            return '';
        }

        usort($chunks, fn ($a, $b) => $b['score'] <=> $a['score']);

        $out = "## Playbook (smernice parsiranja / enterijer)\n\n";
        foreach ($chunks as $chunk) {
            $piece = $chunk['text']."\n\n";
            if (mb_strlen($out.$piece) > $maxChars) {
                break;
            }
            $out .= $piece;
        }

        return trim($out);
    }

    /**
     * @param  list<array<string, mixed>>  $batchRows
     */
    private function contextFromQdrant(array $batchRows, int $maxChars): string
    {
        // Placeholder: implementacija preko ProjectRagRetriever / Qdrant filter collection_key=predmer_playbook
        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $batchRows
     * @return list<string>
     */
    private function collectKeywords(array $batchRows): array
    {
        $kw = [];
        foreach ($batchRows as $row) {
            foreach (['grupa_radova', 'source_sheet', 'opis_aktivnosti'] as $key) {
                $v = mb_strtolower((string) ($row[$key] ?? ''));
                if ($v === '') {
                    continue;
                }
                foreach (preg_split('/[\s,;:.\/\-–—]+/u', $v, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    if (mb_strlen($word) >= 4) {
                        $kw[] = $word;
                    }
                }
            }
        }

        return array_values(array_unique($kw));
    }

    /**
     * @param  list<string>  $keywords
     */
    private function scoreFile(string $raw, string $filename, array $keywords): int
    {
        $hay = mb_strtolower($raw.' '.$filename);
        $score = 0;
        foreach ($keywords as $word) {
            if (str_contains($hay, $word)) {
                $score += 2;
            }
        }
        if (preg_match('/sheet_keywords:\s*(.+)$/mi', $raw, $m)) {
            foreach (preg_split('/,\s*/', trim($m[1])) as $sk) {
                $sk = mb_strtolower(trim($sk));
                foreach ($keywords as $word) {
                    if ($sk !== '' && (str_contains($word, $sk) || str_contains($sk, $word))) {
                        $score += 5;
                    }
                }
            }
        }

        // Uvek uključi JM pravila ako nema boljeg matcha
        if (str_contains($hay, 'prioritet') && str_contains($hay, 'jm')) {
            $score = max($score, 1);
        }

        return $score;
    }

    private function stripFrontmatter(string $raw): string
    {
        if (str_starts_with($raw, '---')) {
            $end = strpos($raw, '---', 3);
            if ($end !== false) {
                return trim(substr($raw, $end + 3));
            }
        }

        return $raw;
    }
}
