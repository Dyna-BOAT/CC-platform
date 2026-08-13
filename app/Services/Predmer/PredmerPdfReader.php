<?php

namespace App\Services\Predmer;

use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use Illuminate\Support\Facades\Log;

/**
 * PDF predmer: native tekst ako postoji, inače PaddleOCR, pa heuristika u Excel-ćelije.
 */
class PredmerPdfReader
{
    public function __construct(
        private readonly PdfTextExtractor $pdf,
        private readonly PaddleOcrClient $ocr,
        private readonly PredmerPdfLineParser $parser,
    ) {}

    public function virtualSheetName(string $fileName): string
    {
        $base = pathinfo($fileName, PATHINFO_FILENAME);
        $base = trim((string) $base);

        return $base !== '' ? $base : 'PDF';
    }

    public static function looksLikePredmerName(string $fileName): bool
    {
        $n = mb_strtolower($fileName);

        return (bool) preg_match(
            '/predmer|predra[cč]un|predracun|boq|koli[cč]in|specifikacij|obim\s*rad|predmjer/u',
            $n
        );
    }

    /**
     * @param  list<string>|null  $onlySheets
     * @return list<array{sheet: string, row_number: int, cells: array<string, mixed>, extract_method: string}>
     */
    public function readFile(string $path, string $displayName, ?array $onlySheets = null): array
    {
        $sheet = $this->virtualSheetName($displayName);
        if ($onlySheets !== null) {
            $ok = false;
            $needle = mb_strtolower(trim($sheet));
            foreach ($onlySheets as $wanted) {
                if (mb_strtolower(trim((string) $wanted)) === $needle) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                return [];
            }
        }

        [$text, $method] = $this->resolveText($path, $displayName);
        $items = $this->parser->parse($text);
        if ($items === []) {
            throw new \RuntimeException(
                'PDF „'.$displayName.'” je pročitan ('.$method.', '.mb_strlen($text).' znakova), '
                .'ali nisu prepoznate stavke predmera (šifra/opis + JM + količina). '
                .'Označite samo PDF predmera, ne crteže. Ako je sken lošeg kvaliteta, pokušajte jasniji sken ili Excel.'
            );
        }

        $out = [];
        foreach ($items as $i => $item) {
            $out[] = [
                'sheet' => $sheet,
                'row_number' => $i + 1,
                'extract_method' => $method,
                'cells' => [
                    'poz' => $item['poz'],
                    'opis' => $item['opis'],
                    'jm' => $item['jm'],
                    'kolicina' => $item['kolicina'],
                    'cena' => $item['cena'],
                    'ukupno' => $item['ukupno'],
                ],
            ];
        }

        return $out;
    }

    /**
     * @return array{0: string, 1: string} text, method
     */
    private function resolveText(string $path, string $displayName): array
    {
        $minChars = (int) config('ai.paddleocr.min_chars', 80);

        $native = '';
        try {
            $native = trim($this->pdf->extractNativeOnly($path));
        } catch (\Throwable $e) {
            Log::info('Predmer PDF: native extract nije uspeo', [
                'file' => $displayName,
                'error' => $e->getMessage(),
            ]);
        }

        if (mb_strlen($native) >= $minChars) {
            Log::info('Predmer PDF: native tekst', [
                'file' => $displayName,
                'chars' => mb_strlen($native),
            ]);

            return [$native, 'pdf-native'];
        }

        if (! $this->ocr->enabled()) {
            throw new \RuntimeException(
                'PDF „'.$displayName.'” je sken (nema tekstualnog sloja). '
                .'PaddleOCR nije uključen (PADDLEOCR_ENABLED). Uključi OCR na PC-u ili dostavi Excel predmer.'
            );
        }

        try {
            $result = $this->ocr->ocrFile($path, $displayName, [
                'max_pages' => (int) config('predmer.pdf.max_pages', 80),
                'dpi' => (int) config('predmer.pdf.dpi', 150),
                'lang' => 'latin',
            ]);
            $ocrText = trim((string) ($result['text'] ?? ''));
        } catch (PaddleOcrException $e) {
            throw new \RuntimeException(
                'PDF „'.$displayName.'” je sken. '.$e->getMessage(),
                0,
                $e
            );
        }

        if ($ocrText === '') {
            throw new \RuntimeException(
                'PaddleOCR nije pročitao tekst iz „'.$displayName.'”. Proveri kvalitet skena ili paddleocr-api.'
            );
        }

        if ($native !== '' && ! str_contains($ocrText, $native)) {
            $ocrText = $native."\n\n".$ocrText;
        }

        Log::info('Predmer PDF: PaddleOCR', [
            'file' => $displayName,
            'chars' => mb_strlen($ocrText),
            'pages_ocr' => $result['pages_ocr'] ?? null,
        ]);

        return [$ocrText, 'pdf-paddleocr'];
    }
}
