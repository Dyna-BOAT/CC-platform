<?php

namespace App\Services\AI\Drive\Extractors;

use App\Services\AI\Ocr\PaddleOcrClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class PdfTextExtractor
{
    public function __construct(
        private readonly PaddleOcrClient $ocr,
    ) {}

    public function supports(string $extension): bool
    {
        return strtolower($extension) === 'pdf';
    }

    public function extract(string $path): string
    {
        $text = $this->extractNativeOnly($path);
        $minChars = (int) config('ai.paddleocr.min_chars', 80);

        if (mb_strlen(trim($text)) >= $minChars) {
            return trim($text);
        }

        if (! $this->ocr->enabled()) {
            return trim($text);
        }

        try {
            $result = $this->ocr->ocrFile($path);
            $ocrText = trim((string) ($result['text'] ?? ''));
            if ($ocrText !== '') {
                Log::info('PDF OCR fallback uspeo', [
                    'path' => $path,
                    'native_chars' => mb_strlen(trim($text)),
                    'ocr_chars' => mb_strlen($ocrText),
                    'pages_ocr' => $result['pages_ocr'] ?? null,
                ]);

                // Ako native ima malo teksta (npr. samo naslov), spoji sa OCR-om.
                if (trim($text) !== '' && ! str_contains($ocrText, trim($text))) {
                    return trim($text)."\n\n".$ocrText;
                }

                return $ocrText;
            }
        } catch (Throwable $e) {
            Log::warning('PDF OCR fallback nije uspeo', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }

        return trim($text);
    }

    /** Samo smalot/pdfparser — bez OCR-a. */
    public function extractNativeOnly(string $path): string
    {
        return trim($this->extractNativeText($path));
    }

    private function extractNativeText(string $path): string
    {
        if (! class_exists(\Smalot\PdfParser\Parser::class)) {
            throw new \RuntimeException('PDF parser nije instaliran. Pokreni: composer require smalot/pdfparser');
        }

        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($path);

            return trim($pdf->getText());
        } catch (Throwable $e) {
            // Neispravan PDF, enkripcija, sken bez tekst sloja ("Missing catalog"), itd.
            Log::warning('Drive ingest: PDF tekst nije izvučen', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }
}
