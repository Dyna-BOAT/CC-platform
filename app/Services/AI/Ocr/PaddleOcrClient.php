<?php

namespace App\Services\AI\Ocr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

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

    /**
     * @return array{text: string, pages_ocr?: int, pages_total?: int, char_count?: int, truncated?: bool}|null
     */
    public function ocrFile(string $absolutePath, ?string $filename = null): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        if (! is_readable($absolutePath)) {
            throw new RuntimeException("OCR: fajl nije čitljiv: {$absolutePath}");
        }

        $base = rtrim((string) config('ai.paddleocr.base_url'), '/');
        $timeout = (int) config('ai.paddleocr.timeout', 600);
        $connectTimeout = (int) config('ai.paddleocr.connect_timeout', 15);
        $maxPages = (int) config('ai.paddleocr.max_pages', 40);
        $dpi = (int) config('ai.paddleocr.dpi', 150);
        $name = $filename ?: basename($absolutePath);

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->attach('file', file_get_contents($absolutePath), $name)
                ->post($base.'/ocr', [
                    'max_pages' => $maxPages,
                    'dpi' => $dpi,
                    'include_pages' => false,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('PaddleOCR nije dostupan', [
                'base' => $base,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                "PaddleOCR ne odgovara na {$base}. Pokreni paddleocr-api (port 8092). ".$e->getMessage(),
                0,
                $e
            );
        }

        if (! $response->successful()) {
            Log::warning('PaddleOCR HTTP greška', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException(sprintf(
                'PaddleOCR failed [%d]: %s',
                $response->status(),
                mb_substr($response->body(), 0, 300)
            ));
        }

        $json = $response->json() ?? [];
        $text = trim((string) ($json['text'] ?? ''));

        return [
            'text' => $text,
            'pages_ocr' => isset($json['pages_ocr']) ? (int) $json['pages_ocr'] : null,
            'pages_total' => isset($json['pages_total']) ? (int) $json['pages_total'] : null,
            'char_count' => isset($json['char_count']) ? (int) $json['char_count'] : mb_strlen($text),
            'truncated' => (bool) ($json['truncated'] ?? false),
        ];
    }
}
