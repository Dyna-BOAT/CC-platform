<?php

namespace App\Services\DocumentAi;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PP-StructureV3 lokalni FastAPI (/structure). Disabled dok servis nije digunut.
 */
class PpStructureDocumentAiProvider implements DocumentAiProvider
{
    public function name(): string
    {
        return 'pp_structure';
    }

    public function enabled(): bool
    {
        return (bool) config('ai.pp_structure.enabled', false)
            && filled(config('ai.pp_structure.base_url'));
    }

    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument
    {
        if (! $this->enabled()) {
            throw DocumentAiException::disabled($this->name());
        }

        if (! is_readable($absolutePath)) {
            throw new DocumentAiException('Fajl nije čitljiv: '.$absolutePath, 'file');
        }

        $base = rtrim((string) config('ai.pp_structure.base_url'), '/');
        $timeout = (int) config('ai.pp_structure.timeout', 600);
        $name = $filename ?: basename($absolutePath);

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout((int) config('ai.pp_structure.connect_timeout', 15))
                ->attach('file', (string) file_get_contents($absolutePath), $name)
                ->post($base.'/structure');
        } catch (\Throwable $e) {
            Log::warning('PP-Structure nije dostupan', ['base' => $base, 'error' => $e->getMessage()]);
            throw new DocumentAiException('PP-Structure: '.$e->getMessage(), 'unreachable', $e);
        }

        if (! $response->successful()) {
            throw new DocumentAiException(
                'PP-Structure HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300),
                'http'
            );
        }

        $json = $response->json() ?? [];
        $markdown = trim((string) ($json['markdown'] ?? $json['md'] ?? ''));
        $text = trim((string) ($json['text'] ?? ''));
        $tables = [];
        if (is_array($json['tables'] ?? null)) {
            foreach ($json['tables'] as $t) {
                $cells = $t['cells'] ?? $t['data'] ?? null;
                if (is_array($cells) && $cells !== []) {
                    $tables[] = [
                        'cells' => $cells,
                        'page' => isset($t['page']) ? (int) $t['page'] : null,
                    ];
                }
            }
        }
        if ($tables === [] && $markdown !== '') {
            $tables = MarkdownTableParser::parse($markdown);
        }

        if ($markdown === '' && $text === '' && $tables === []) {
            throw DocumentAiException::emptyResult($this->name());
        }

        return new NormalizedDocument(
            source: $this->name(),
            markdown: $markdown,
            text: $text,
            tables: $tables,
            pages: [],
            raw: $json,
        );
    }
}
