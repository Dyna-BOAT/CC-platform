<?php

namespace App\Services\AI\Docling;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klijent ka Docling Serve (PDF → čitljiv tekst za glas).
 *
 * @see https://github.com/docling-project/docling-serve
 */
class DoclingClient
{
    public function enabled(): bool
    {
        return (bool) config('ai.docling.enabled', false)
            && filled(config('ai.docling.base_url'));
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('ai.docling.base_url'), '/');
    }

    /**
     * @return array{text: string, markdown: string, pages: int|null, source: string}
     *
     * @throws DoclingException
     */
    public function convertFile(string $absolutePath, ?string $filename = null): array
    {
        if (! $this->enabled()) {
            throw DoclingException::disabled();
        }

        if (! is_readable($absolutePath)) {
            throw new DoclingException("fajl nije čitljiv: {$absolutePath}", 'file');
        }

        $base = $this->baseUrl();
        $timeout = (int) config('ai.docling.timeout', 300);
        $connectTimeout = (int) config('ai.docling.connect_timeout', 8);
        $name = $filename ?: basename($absolutePath);
        $tableMode = (string) config('ai.docling.table_mode', 'fast');
        $doOcr = (bool) config('ai.docling.do_ocr', true);

        $endpoints = [
            $base.'/v1/convert/file',
            $base.'/v1alpha/convert/file',
        ];

        $lastHttp = null;
        foreach ($endpoints as $url) {
            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->attach('files', (string) file_get_contents($absolutePath), $name, [
                        'Content-Type' => 'application/pdf',
                    ])
                    ->post($url, [
                        'to_formats' => ['text', 'md'],
                        'do_ocr' => $doOcr ? 'true' : 'false',
                        'force_ocr' => config('ai.docling.force_ocr') ? 'true' : 'false',
                        'image_export_mode' => 'placeholder',
                        'table_mode' => in_array($tableMode, ['fast', 'accurate'], true) ? $tableMode : 'fast',
                    ]);
            } catch (ConnectionException $e) {
                Log::warning('Docling nije dostupan', [
                    'base' => $base,
                    'error' => $e->getMessage(),
                ]);

                throw DoclingException::unreachable($base, $e);
            }

            if ($response->status() === 404) {
                $lastHttp = $response;
                continue;
            }

            if (! $response->successful()) {
                Log::warning('Docling HTTP greška', [
                    'url' => $url,
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);

                throw DoclingException::httpFailed($response->status(), $response->body());
            }

            $parsed = $this->parseResponse($response->json() ?? []);
            if ($parsed['text'] === '' && $parsed['markdown'] === '') {
                throw DoclingException::emptyResult();
            }

            if ($parsed['text'] === '') {
                $parsed['text'] = $this->markdownToPlain($parsed['markdown']);
            }

            return $parsed;
        }

        throw DoclingException::httpFailed(
            $lastHttp?->status() ?? 404,
            $lastHttp?->body() ?? 'Docling convert endpoint nije pronađen.'
        );
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{text: string, markdown: string, pages: int|null, source: string}
     */
    public function parseResponse(array $json): array
    {
        $document = is_array($json['document'] ?? null) ? $json['document'] : $json;
        $text = trim((string) ($document['text_content'] ?? $document['text'] ?? ''));
        $markdown = trim((string) ($document['md_content'] ?? $document['markdown'] ?? ''));
        $pages = $document['pages'] ?? $json['pages'] ?? null;

        return [
            'text' => $text,
            'markdown' => $markdown,
            'pages' => is_numeric($pages) ? (int) $pages : null,
            'source' => 'docling',
        ];
    }

    public function markdownToPlain(string $markdown): string
    {
        $text = $markdown;
        $text = preg_replace('/!\[[^\]]*]\([^)]*\)/', '', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)]\([^)]*\)/', '$1', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s*/m', '', $text) ?? $text;
        $text = preg_replace('/(\*\*|__|`+)/u', '', $text) ?? $text;
        $text = preg_replace('/^\s*(?:[-+]|[*])\s+/m', '', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
