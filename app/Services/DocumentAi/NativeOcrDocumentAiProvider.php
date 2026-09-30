<?php

namespace App\Services\DocumentAi;

use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use Illuminate\Support\Facades\Log;

/**
 * Fallback: native PDF tekst ili PaddleOCR flat text (bez layout tabela).
 */
class NativeOcrDocumentAiProvider implements DocumentAiProvider
{
    public function __construct(
        private readonly PdfTextExtractor $pdf,
        private readonly PaddleOcrClient $ocr,
    ) {}

    public function name(): string
    {
        return 'native_ocr';
    }

    public function enabled(): bool
    {
        return true;
    }

    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument
    {
        $minChars = (int) config('ai.paddleocr.min_chars', 80);
        $native = '';
        try {
            $native = trim($this->pdf->extractNativeOnly($absolutePath));
        } catch (\Throwable $e) {
            Log::info('Document AI native PDF extract failed', ['error' => $e->getMessage()]);
        }

        $text = $native;
        $source = 'native';
        $forceScan = (bool) config('ai.offer_pdf.force_scan', false);

        if ($forceScan || mb_strlen($native) < $minChars) {
            if (! $this->ocr->enabled()) {
                if ($native === '') {
                    throw new DocumentAiException(
                        'PDF nema tekstualni sloj, a PaddleOCR nije uključen (PADDLEOCR_ENABLED).',
                        'disabled'
                    );
                }
            } else {
                try {
                    $result = $this->ocr->ocrFile($absolutePath, $filename ?: basename($absolutePath), [
                        'max_pages' => (int) config('ai.paddleocr.max_pages', 40),
                        'dpi' => (int) config('ai.paddleocr.dpi', 150),
                    ]);
                    $ocrText = trim((string) ($result['text'] ?? ''));
                    if ($ocrText !== '') {
                        if ($forceScan) {
                            $text = $ocrText;
                        } else {
                            $text = $native !== '' && ! str_contains($ocrText, $native)
                                ? $native."\n\n".$ocrText
                                : $ocrText;
                        }
                        $source = 'paddleocr';
                    }
                } catch (PaddleOcrException $e) {
                    if ($native === '') {
                        throw new DocumentAiException(
                            'PDF je sken (nema teksta), a PaddleOCR nije dostupan. '
                            .'Pokreni Docling na serveru: docker compose --profile docling up -d docling. '
                            .'('.mb_substr($e->getMessage(), 0, 120).')',
                            'ocr',
                            $e
                        );
                    }
                }
            }
        }

        $text = trim($text);
        if ($text === '') {
            throw DocumentAiException::emptyResult($this->name());
        }

        return new NormalizedDocument(
            source: $source,
            markdown: '',
            text: $text,
            tables: [],
            pages: [],
            raw: null,
        );
    }
}
