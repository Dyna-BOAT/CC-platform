<?php

namespace App\Services\Finance;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class UgovorInvestitorRekapitulacijaExtractor
{
    public function __construct(
        private readonly ProjectStorage $projectStorage,
        private readonly PdfTextExtractor $pdf,
        private readonly PaddleOcrClient $ocr,
        private readonly OllamaChatService $ollama,
    ) {}

    /**
     * @return array{
     *   stavke: list<array{naziv: string, iznos: ?float, procenat: ?float}>,
     *   source: string,
     *   text_chars: int,
     *   section_chars: int,
     *   method: string
     * }
     */
    public function extractFromUgovor(Project $project, UgovorInvestitor $ugovor): array
    {
        $fileId = trim((string) ($ugovor->ugovor_dokument_google_file_id ?? ''));
        if ($fileId === '') {
            throw new \RuntimeException('Na ugovoru nema sačuvanog PDF dokumenta. Prvo uploadujte ugovor (PDF).');
        }

        $temp = null;
        try {
            $temp = $this->projectStorage->downloadGoogleFileIdToTemp($project, $fileId, 'pdf');

            return $this->extractFromLocalPdf($temp, 'drive:'.$fileId);
        } finally {
            if ($temp && is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    /**
     * @return array{
     *   stavke: list<array{naziv: string, iznos: ?float, procenat: ?float}>,
     *   source: string,
     *   text_chars: int,
     *   section_chars: int,
     *   method: string
     * }
     */
    public function extractFromUploadedPdf(UploadedFile $file): array
    {
        $temp = $file->getRealPath();
        if (! $temp || ! is_file($temp)) {
            throw new \RuntimeException('Uploadovani PDF nije dostupan.');
        }

        return $this->extractFromLocalPdf($temp, 'upload:'.$file->getClientOriginalName());
    }

    /**
     * @return array{
     *   stavke: list<array{naziv: string, iznos: ?float, procenat: ?float}>,
     *   source: string,
     *   text_chars: int,
     *   section_chars: int,
     *   method: string
     * }
     */
    public function extractFromLocalPdf(string $path, string $source = 'local'): array
    {
        $text = $this->resolvePdfText($path);
        if ($text === '') {
            throw new \RuntimeException($this->emptyTextHint());
        }

        $section = $this->sliceRekapitulacijaSection($text);
        $stavke = $this->parseHeuristically($section !== '' ? $section : $text);
        $method = 'heuristic';

        if (count($stavke) < 2) {
            try {
                $aiRows = $this->parseWithOllama($section !== '' ? $section : mb_substr($text, 0, 12000));
                if (count($aiRows) >= count($stavke)) {
                    $stavke = $aiRows;
                    $method = 'ollama';
                }
            } catch (\Throwable $e) {
                Log::warning('Rekapitulacija Ollama parse failed', ['error' => $e->getMessage()]);
                if ($stavke === []) {
                    throw new \RuntimeException(
                        'Nije moguće automatski pročitati rekapitulaciju iz PDF-a. '
                        .'Heuristika nije našla redove, a AI nije uspeo: '.$e->getMessage()
                    );
                }
            }
        }

        if ($stavke === []) {
            throw new \RuntimeException('U PDF tekstu nije pronađena tabela završne rekapitulacije. Unesite redove ručno.');
        }

        return [
            'stavke' => $stavke,
            'source' => $source,
            'text_chars' => mb_strlen($text),
            'section_chars' => mb_strlen($section),
            'method' => $method,
        ];
    }

    /**
     * Native PDF text, pa eksplicitni OCR nad poslednjim stranama (rekapitulacija je obično na kraju).
     */
    private function resolvePdfText(string $path): string
    {
        $minChars = (int) config('ai.paddleocr.min_chars', 80);
        $native = '';
        try {
            $native = $this->pdf->extractNativeOnly($path);
        } catch (\Throwable $e) {
            Log::warning('Rekapitulacija: native PDF extract failed', ['error' => $e->getMessage()]);
        }

        // Ako native već ima dovoljno teksta i izgleda da ima rekapitulaciju — koristi ga.
        if (mb_strlen($native) >= $minChars && $this->sliceRekapitulacijaSection($native) !== '') {
            return $native;
        }
        if (mb_strlen($native) >= max(400, $minChars * 3)) {
            return $native;
        }

        if (! $this->ocr->enabled()) {
            if ($native !== '') {
                return $native;
            }
            throw PaddleOcrException::disabled();
        }

        try {
            // Prvo poslednje strane (gde je rekapitulacija), pa po potrebi početak.
            $ocrEnd = $this->ocr->ocrFile($path, basename($path), [
                'max_pages' => min(20, (int) config('ai.paddleocr.max_pages', 40)),
                'from_end' => true,
                'dpi' => (int) config('ai.paddleocr.dpi', 150),
            ]);
            $ocrText = trim((string) ($ocrEnd['text'] ?? ''));

            if ($ocrText === '' || $this->sliceRekapitulacijaSection($ocrText) === '') {
                $ocrStart = $this->ocr->ocrFile($path, basename($path), [
                    'max_pages' => min(15, (int) config('ai.paddleocr.max_pages', 40)),
                    'from_end' => false,
                ]);
                $startText = trim((string) ($ocrStart['text'] ?? ''));
                if ($startText !== '') {
                    $ocrText = trim($ocrText."\n\n".$startText);
                }
            }

            if ($ocrText !== '') {
                Log::info('Rekapitulacija OCR uspeo', [
                    'native_chars' => mb_strlen($native),
                    'ocr_chars' => mb_strlen($ocrText),
                    'pages_ocr' => $ocrEnd['pages_ocr'] ?? null,
                ]);

                return $native !== '' && ! str_contains($ocrText, $native)
                    ? trim($native."\n\n".$ocrText)
                    : $ocrText;
            }

            if ($native !== '') {
                return $native;
            }

            throw PaddleOcrException::emptyResult();
        } catch (PaddleOcrException $e) {
            // Greške PaddleOCR-a uvek prikaži jasno (ne sakrivaj iza generičke poruke).
            throw $e;
        } catch (\Throwable $e) {
            if ($native !== '') {
                Log::warning('Rekapitulacija OCR failed, using native', ['error' => $e->getMessage()]);

                return $native;
            }
            throw new PaddleOcrException(
                'neočekivana greška: '.$e->getMessage(),
                'unknown',
                $e
            );
        }
    }

    private function emptyTextHint(): string
    {
        if (! $this->ocr->enabled()) {
            return PaddleOcrException::disabled()->getMessage();
        }

        return 'PaddleOCR: iz PDF-a nije izvučen tekst. Proveri paddleocr-api (php artisan paddleocr:test).';
    }

    private function sliceRekapitulacijaSection(string $text): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        if (! preg_match(
            '/(?:zavr[sš]na\s+rekapitulacija|rekapitulacija(?:\s+radova)?|rekapitulacija\s+ugovora)\b/iu',
            $normalized,
            $m,
            PREG_OFFSET_CAPTURE
        )) {
            return '';
        }

        $start = $m[0][1];
        $tail = mb_substr($normalized, $this->byteOffsetToCharOffset($normalized, $start));

        // Ograniči na razuman deo posle naslova (do sledećeg velikog odeljka ili kraja)
        if (preg_match(
            '/\n\s*(?:[ČĆCc]lan\s+\d+|OPŠTE\s+ODREDBE|ZAVR[ŠS]NE\s+ODREDBE|POTPISI|PRIMOPREDAJA|GARANTNI\s+ROK)\b/u',
            $tail,
            $endMatch,
            PREG_OFFSET_CAPTURE
        )) {
            $end = $this->byteOffsetToCharOffset($tail, $endMatch[0][1]);
            if ($end > 80) {
                $tail = mb_substr($tail, 0, $end);
            }
        }

        return trim(mb_substr($tail, 0, 8000));
    }

    private function byteOffsetToCharOffset(string $text, int $byteOffset): int
    {
        if ($byteOffset <= 0) {
            return 0;
        }
        $prefix = substr($text, 0, $byteOffset);

        return mb_strlen($prefix);
    }

    /**
     * @return list<array{naziv: string, iznos: ?float, procenat: ?float}>
     */
    private function parseHeuristically(string $text): array
    {
        $lines = preg_split('/\n+/u', $text) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');
            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }
            if (preg_match('/^(?:zavr[sš]na\s+)?rekapitulacija\b/iu', $line)) {
                continue;
            }
            if (preg_match('/^(?:ukupno|sve\s*ukupno|ukupna\s+vrednost)\b/iu', $line)) {
                break;
            }
            if (preg_match('/^(?:pdv|bez\s+pdv|sa\s+pdv|valuta|napomena)\b/iu', $line)) {
                continue;
            }

            $parsed = $this->parseLine($line);
            if ($parsed === null) {
                continue;
            }
            $rows[] = $parsed;
        }

        return $this->uniqueByNaziv($rows);
    }

    /**
     * @return array{naziv: string, iznos: ?float, procenat: ?float}|null
     */
    private function parseLine(string $line): ?array
    {
        // Rimski / broj + naziv + iznos (+ opcioni %)
        // npr. "I ARHITEKTONSKI RADOVI 1.234.567,89" ili "2. Elektro radovi 12,50% 50000"
        if (preg_match(
            '/^(?:([IVXLCDM]{1,8}|[0-9]{1,2})[\.\)\:]?\s+)?(.+?)\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*(?:(€|EUR|RSD|din\.?)?\s*)?(?:\(?\s*((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*%\s*\)?)?$/iu',
            $line,
            $m
        )) {
            $naziv = trim((string) ($m[2] ?? ''));
            $naziv = preg_replace('/\s+/u', ' ', $naziv) ?? $naziv;
            $naziv = trim($naziv, " \t-–—:");
            if ($naziv === '' || mb_strlen($naziv) < 2) {
                return null;
            }
            if (preg_match('/^(?:ukupno|pdv|bez|sa)\b/iu', $naziv)) {
                return null;
            }

            $iznos = $this->parseAmount($m[3] ?? null);
            $procenat = isset($m[5]) && $m[5] !== '' ? $this->parseAmount($m[5]) : null;
            if ($procenat !== null && $procenat > 100) {
                // Ponekad regex uhvati iznos kao "procenat" — ignoriši
                $procenat = null;
            }

            // Ako je "iznos" zapravo mali procenat a nema pravog iznosa:
            if ($iznos !== null && $iznos <= 100 && str_contains($line, '%') && ! isset($m[5])) {
                $procenat = $iznos;
                $iznos = null;
            }

            return [
                'naziv' => mb_strtoupper(mb_substr($naziv, 0, 1)).mb_substr($naziv, 1),
                'iznos' => $iznos,
                'procenat' => $procenat,
            ];
        }

        // Naziv + samo procenat
        if (preg_match(
            '/^(?:([IVXLCDM]{1,8}|[0-9]{1,2})[\.\)\:]?\s+)?(.+?)\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*%\s*$/iu',
            $line,
            $m
        )) {
            $naziv = trim((string) ($m[2] ?? ''));
            if ($naziv === '' || mb_strlen($naziv) < 2) {
                return null;
            }
            $proc = $this->parseAmount($m[3] ?? null);

            return [
                'naziv' => $naziv,
                'iznos' => null,
                'procenat' => $proc !== null ? min(100, $proc) : null,
            ];
        }

        return null;
    }

    private function parseAmount(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', '', (string) $raw) ?? '');
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        }

        return round((float) $s, 2);
    }

    /**
     * @return list<array{naziv: string, iznos: ?float, procenat: ?float}>
     */
    private function parseWithOllama(string $text): array
    {
        $prompt = <<<'PROMPT'
Iz teksta ugovora o izvođenju radova izvuci tabelu ZAVRŠNE REKAPITULACIJE (discipline / stavke radova sa iznosima).
Vrati ISKLJUČIVO JSON objekat oblika:
{"stavke":[{"naziv":"ARHITEKTONSKI RADOVI","iznos":123456.78,"procenat":null}]}
Pravila:
- samo stavke rekapitulacije, ne članove ugovora
- iznos kao broj (bez hiljadnih tačaka), decimalna tačka
- procenat ako postoji (0-100), inače null
- ako nema stavki: {"stavke":[]}
PROMPT;

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => 'Ti si parser finansijskih tabela iz ugovora. Odgovaraj samo JSON-om.'],
            ['role' => 'user', 'content' => $prompt."\n\nTEKST:\n".$text],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.1,
            'num_predict' => 1500,
            'max_context_chars' => 14000,
        ]);

        $json = json_decode($raw, true);
        if (! is_array($json)) {
            if (preg_match('/\{.*\}/s', $raw, $m)) {
                $json = json_decode($m[0], true);
            }
        }
        if (! is_array($json)) {
            return [];
        }

        $list = $json['stavke'] ?? $json['rows'] ?? $json['items'] ?? null;
        if (! is_array($list)) {
            return [];
        }

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $naziv = trim((string) ($row['naziv'] ?? $row['name'] ?? $row['disciplina'] ?? ''));
            if ($naziv === '') {
                continue;
            }
            $iznos = $row['iznos'] ?? $row['amount'] ?? $row['vrednost'] ?? null;
            $proc = $row['procenat'] ?? $row['percent'] ?? $row['pct'] ?? null;
            $out[] = [
                'naziv' => $naziv,
                'iznos' => is_numeric($iznos) ? round((float) $iznos, 2) : $this->parseAmount($iznos),
                'procenat' => is_numeric($proc) ? min(100, round((float) $proc, 2)) : $this->parseAmount($proc),
            ];
        }

        return $this->uniqueByNaziv($out);
    }

    /**
     * @param  list<array{naziv: string, iznos: ?float, procenat: ?float}>  $rows
     * @return list<array{naziv: string, iznos: ?float, procenat: ?float}>
     */
    private function uniqueByNaziv(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim($row['naziv']));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }

        return $out;
    }
}
