<?php

namespace App\Services\DocumentAi;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Mistral OCR cloud — samo ako MISTRAL_OCR_ENABLED=true.
 */
class MistralOcrDocumentAiProvider implements DocumentAiProvider
{
    public function name(): string
    {
        return 'mistral';
    }

    public function enabled(): bool
    {
        return (bool) config('ai.mistral_ocr.enabled', false)
            && filled(config('ai.mistral_ocr.api_key'));
    }

    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument
    {
        if (! $this->enabled()) {
            throw DocumentAiException::disabled($this->name());
        }

        if (! is_readable($absolutePath)) {
            throw new DocumentAiException('Fajl nije čitljiv: '.$absolutePath, 'file');
        }

        $apiKey = (string) config('ai.mistral_ocr.api_key');
        $base = rtrim((string) config('ai.mistral_ocr.base_url', 'https://api.mistral.ai'), '/');
        $model = (string) config('ai.mistral_ocr.model', 'mistral-ocr-latest');
        $b64 = base64_encode((string) file_get_contents($absolutePath));
        $name = $filename ?: basename($absolutePath);
        $mime = str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'image/jpeg';

        try {
            $response = Http::timeout((int) config('ai.mistral_ocr.timeout', 300))
                ->withToken($apiKey)
                ->post($base.'/v1/ocr', [
                    'model' => $model,
                    'document' => [
                        'type' => 'document_url',
                        'document_url' => 'data:'.$mime.';base64,'.$b64,
                    ],
                    'include_image_base64' => false,
                ]);
        } catch (\Throwable $e) {
            Log::warning('Mistral OCR nije dostupan', ['error' => $e->getMessage()]);
            throw new DocumentAiException('Mistral OCR: '.$e->getMessage(), 'unreachable', $e);
        }

        if (! $response->successful()) {
            throw new DocumentAiException(
                'Mistral OCR HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300),
                'http'
            );
        }

        $json = $response->json() ?? [];
        $markdown = '';
        $pages = [];
        foreach ($json['pages'] ?? [] as $page) {
            $md = trim((string) ($page['markdown'] ?? ''));
            if ($md !== '') {
                $markdown .= ($markdown !== '' ? "\n\n" : '').$md;
                $pages[] = ['page' => $page['index'] ?? null, 'text' => $md];
            }
        }
        $tables = MarkdownTableParser::parse($markdown);
        if ($markdown === '') {
            throw DocumentAiException::emptyResult($this->name());
        }

        return new NormalizedDocument(
            source: $this->name(),
            markdown: $markdown,
            text: strip_tags(str_replace(['|', '#'], ' ', $markdown)),
            tables: $tables,
            pages: $pages,
            raw: $json,
        );
    }
}
