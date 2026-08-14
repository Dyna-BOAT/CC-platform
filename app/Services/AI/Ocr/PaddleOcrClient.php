<?php

namespace App\Services\AI\Ocr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klijent ka lokalnom PaddleOCR FastAPI servisu (PDF crteži / skenovi).
 */
class PaddleOcrClient
{
    public function enabled(): bool
    {
        return (bool) config('ai.paddleocr.enabled', false)
            && filled(config('ai.paddleocr.base_url'));
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('ai.paddleocr.base_url'), '/');
    }

    /**
     * @param  array{
     *   max_pages?: int,
     *   dpi?: int,
     *   from_end?: bool,
     *   start_page?: int,
     *   end_page?: int,
     *   include_pages?: bool,
     *   lang?: string
     * }  $options
     * @return array{
     *   text: string,
     *   pages_ocr?: int,
     *   pages_total?: int,
     *   char_count?: int,
     *   truncated?: bool,
     *   pages?: list<array{page: int, text: string, lines?: list<string>}>
     * }
     *
     * @throws PaddleOcrException
     */
    public function ocrFile(string $absolutePath, ?string $filename = null, array $options = []): array
    {
        if (! $this->enabled()) {
            throw PaddleOcrException::disabled();
        }

        if (! is_readable($absolutePath)) {
            throw new PaddleOcrException("fajl nije čitljiv: {$absolutePath}", 'file');
        }

        $base = $this->baseUrl();
        $timeout = (int) config('ai.paddleocr.timeout', 600);
        $connectTimeout = (int) config('ai.paddleocr.connect_timeout', 15);
        $maxPages = (int) ($options['max_pages'] ?? config('ai.paddleocr.max_pages', 40));
        $dpi = (int) ($options['dpi'] ?? config('ai.paddleocr.dpi', 150));
        $fromEnd = (bool) ($options['from_end'] ?? false);
        $startPage = isset($options['start_page']) ? max(1, (int) $options['start_page']) : null;
        $endPage = isset($options['end_page']) ? max(1, (int) $options['end_page']) : null;
        $includePages = (bool) ($options['include_pages'] ?? false);
        $lang = isset($options['lang']) ? strtolower(trim((string) $options['lang'])) : '';
        $name = $filename ?: basename($absolutePath);

        $form = [
            'max_pages' => $maxPages,
            'dpi' => $dpi,
            'include_pages' => $includePages ? '1' : '0',
            'from_end' => $fromEnd ? '1' : '0',
        ];
        if ($startPage !== null) {
            $form['start_page'] = $startPage;
        }
        if ($endPage !== null) {
            $form['end_page'] = max($startPage ?? 1, $endPage);
        }
        if ($lang !== '' && in_array($lang, ['latin', 'cyrillic', 'en'], true)) {
            $form['lang'] = $lang;
        }

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->attach('file', file_get_contents($absolutePath), $name)
                ->post($base.'/ocr', $form);
        } catch (ConnectionException $e) {
            Log::warning('PaddleOCR nije dostupan', [
                'base' => $base,
                'error' => $e->getMessage(),
            ]);

            throw PaddleOcrException::unreachable($base, $e);
        }

        if (! $response->successful()) {
            Log::warning('PaddleOCR HTTP greška', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw PaddleOcrException::httpFailed($response->status(), $response->body());
        }

        $json = $response->json() ?? [];
        $text = trim((string) ($json['text'] ?? ''));
        $pages = [];
        if ($includePages && is_array($json['pages'] ?? null)) {
            foreach ($json['pages'] as $page) {
                if (! is_array($page) || ! isset($page['page'])) {
                    continue;
                }
                $pages[] = [
                    'page' => (int) $page['page'],
                    'text' => trim((string) ($page['text'] ?? '')),
                    'lines' => array_values(array_filter(
                        is_array($page['lines'] ?? null) ? $page['lines'] : [],
                        'is_string'
                    )),
                ];
            }
        }

        return [
            'text' => $text,
            'pages_ocr' => isset($json['pages_ocr']) ? (int) $json['pages_ocr'] : null,
            'pages_total' => isset($json['pages_total']) ? (int) $json['pages_total'] : null,
            'char_count' => isset($json['char_count']) ? (int) $json['char_count'] : mb_strlen($text),
            'truncated' => (bool) ($json['truncated'] ?? false),
            'pages' => $pages,
        ];
    }
}
