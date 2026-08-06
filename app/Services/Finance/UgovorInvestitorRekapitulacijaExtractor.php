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
        // Heuristika SAMO nad rekapitulacijom (nikad ceo ugovor — pravi šum).
        $parseTarget = $section !== '' ? $section : $this->sliceLikelyEndTable($text);
        $stavke = $this->parseHeuristically($parseTarget);
        $method = 'heuristic';

        if (count($stavke) < 2) {
            try {
                $aiRows = $this->parseWithOllama($parseTarget !== '' ? $parseTarget : mb_substr($text, -8000));
                if (count($aiRows) >= max(2, count($stavke))) {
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

        // Preferiraj "završna rekapitulacija", pa generički naslov.
        $matched = null;
        foreach ([
            '/zavr[sš]na\s+rekapitulacija\b/iu',
            '/rekapitulacija\s+(?:radova|ugovora|ponude)\b/iu',
            '/\brekapitulacija\b/iu',
        ] as $pattern) {
            if (preg_match($pattern, $normalized, $m, PREG_OFFSET_CAPTURE)) {
                $matched = $m;
                break;
            }
        }
        if ($matched === null) {
            return '';
        }

        $start = $matched[0][1];
        $tail = mb_substr($normalized, $this->byteOffsetToCharOffset($normalized, $start));

        // Seći na UKUPNO / sledeći član / potpise — čim se pojavi.
        if (preg_match(
            '/\n\s*(?:'
            . 'ukupno(?:\s+za\s+ponudu|\s+bez\s+pdv|\s+sa\s+pdv)?|'
            . 'sve\s*ukupno|sveukupno|ukupna\s+vrednost|'
            . '[ČĆCc]lan\s+\d+|'
            . 'OPŠTE\s+ODREDBE|ZAVR[ŠS]NE\s+ODREDBE|POTPISI|PRIMOPREDAJA|GARANTNI\s+ROK|'
            . 'U\s+BEOGRADU|Sastavni\s+deo'
            . ')\b/iu',
            $tail,
            $endMatch,
            PREG_OFFSET_CAPTURE
        )) {
            $end = $this->byteOffsetToCharOffset($tail, $endMatch[0][1]);
            if ($end > 40) {
                $tail = mb_substr($tail, 0, $end);
            }
        }

        // Rekapitulacija je kratka tabela — ne vuči hiljade znakova ugovora.
        return trim(mb_substr($tail, 0, 3500));
    }

    /**
     * Ako nema naslova "rekapitulacija", uzmi samo kraj dokumenta (gde tabela obično jeste).
     */
    private function sliceLikelyEndTable(string $text): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $len = mb_strlen($normalized);
        if ($len <= 2500) {
            return trim($normalized);
        }

        return trim(mb_substr($normalized, -2500));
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
        if (trim($text) === '') {
            return [];
        }

        $rawLines = preg_split('/\n+/u', $text) ?: [];
        $lines = [];
        foreach ($rawLines as $line) {
            $line = $this->normalizeOcrLine($line);
            if ($line === '' || mb_strlen($line) < 2) {
                continue;
            }
            $lines[] = $line;
        }

        // OCR često stavi iznos u sledeći red — spoji "naziv" + "samo broj".
        $merged = [];
        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            $next = $lines[$i + 1] ?? null;
            if (
                $next !== null
                && ! $this->lineLooksLikeAmountOnly($line)
                && $this->lineLooksLikeAmountOnly($next)
                && $this->looksLikeDisciplineLabel($line)
                && ! preg_match('/\d{1,3}(?:[.\s]\d{3})+(?:[,.]\d{1,2})?|\d+[,.]\d{2}\b/u', $line)
            ) {
                $merged[] = trim($line.' '.$next);
                $i++;
                continue;
            }
            $merged[] = $line;
        }

        $rows = [];
        foreach ($merged as $line) {
            if (preg_match('/^(?:zavr[sš]na\s+)?rekapitulacija\b/iu', $line)) {
                continue;
            }
            if (preg_match('/^(?:ukupno|sve\s*ukupno|ukupna\s+vrednost|sveukupno)\b/iu', $line)) {
                break;
            }
            if (preg_match('/^(?:pdv|bez\s+pdv|sa\s+pdv|valuta|napomena|rbr|rb\.?|opis|vrednost|iznos|red\.?\s*br)\b/iu', $line)) {
                continue;
            }
            // Preskoči dugačke rečenice iz tela ugovora.
            if (mb_strlen($line) > 140 || str_word_count($line) > 14) {
                continue;
            }

            $parsed = $this->parseLine($line);
            if ($parsed === null) {
                continue;
            }
            if (! $this->isPlausibleRekapRow($parsed, $line)) {
                continue;
            }
            $rows[] = $parsed;

            // Završna rekapitulacija retko ima > 20 disciplina.
            if (count($rows) >= 20) {
                break;
            }
        }

        return $this->uniqueByNaziv($rows);
    }

    private function normalizeOcrLine(string $line): string
    {
        $line = str_replace(["\xc2\xa0", "\xe2\x80\xaf", "\xe2\x80\x89"], ' ', $line);
        $line = preg_replace('/[ \t]+/u', ' ', $line) ?? $line;

        return trim($line);
    }

    private function lineLooksLikeAmountOnly(string $line): bool
    {
        $s = preg_replace('/(?:€|EUR|RSD|din\.?)/iu', '', $line) ?? $line;
        $s = trim($s);

        return (bool) preg_match(
            '/^[\(+-]?\s*(?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?\s*[\)]?\s*%?\s*$/u',
            $s
        );
    }

    private function looksLikeDisciplineLabel(string $line): bool
    {
        $s = trim($line);
        if ($s === '' || mb_strlen($s) < 3) {
            return false;
        }
        if (preg_match('/^(?:[IVXLCDM]{1,8}|[0-9]{1,2})[\.\)\:]?\s+\S+/iu', $s)) {
            return true;
        }
        if (preg_match('/\b(?:radovi|instalacije|konstrukcij|arhitekton|elektro|ma[sš]insk|hidro|geodet|priprem|zavr[sš]n)\w*/iu', $s)) {
            return true;
        }
        // Kratka oznaka discipline (bez dugačkog teksta ugovora)
        return mb_strlen($s) <= 60 && str_word_count($s) <= 6;
    }

    /**
     * @param  array{naziv: string, iznos: ?float, procenat: ?float}  $row
     */
    private function isPlausibleRekapRow(array $row, string $line): bool
    {
        $naziv = $row['naziv'];
        if (! $this->looksLikeDisciplineLabel($naziv) && ! $this->looksLikeDisciplineLabel($line)) {
            return false;
        }
        // Mora postojati smislen iznos ili % (ne prazan red).
        $iznos = $row['iznos'];
        $proc = $row['procenat'];
        if ($iznos === null && $proc === null) {
            return false;
        }
        // Iznos stavke ugovora: bar hiljada, ili format sa hiljadnim separatorom u redu.
        if ($iznos !== null) {
            $hasThousandFmt = (bool) preg_match('/\d{1,3}(?:[.\s]\d{3})+(?:[,.]\d{1,2})?/', $line);
            if ($iznos < 1000 && ! $hasThousandFmt && $proc === null) {
                return false;
            }
        }
        // Naziv ne sme biti čist broj / datum.
        if (preg_match('/^\d+([.,]\d+)?$/', $naziv)) {
            return false;
        }

        return true;
    }

    /**
     * @return array{naziv: string, iznos: ?float, procenat: ?float}|null
     */
    private function parseLine(string $line): ?array
    {
        // Naziv + samo procenat na kraju
        if (preg_match(
            '/^(?:([IVXLCDM]{1,8}|[0-9]{1,2})[\.\)\:]?\s+)?(.+?)\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*%\s*$/iu',
            $line,
            $m
        )) {
            $naziv = $this->cleanNaziv((string) ($m[2] ?? ''));
            if ($naziv === null) {
                return null;
            }
            $proc = $this->parseAmount($m[3] ?? null);

            return [
                'naziv' => $naziv,
                'iznos' => null,
                'procenat' => $proc !== null ? min(100.0, $proc) : null,
            ];
        }

        // Rimski / broj + naziv + iznos (+ valuta) (+ opcioni %)
        if (preg_match(
            '/^(?:([IVXLCDM]{1,8}|[0-9]{1,2})[\.\)\:]?\s+)?(.+?)\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*(?:€|EUR|RSD|din\.?)?\s*(?:\(?\s*((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*%\s*\)?)?$/iu',
            $line,
            $m
        )) {
            $naziv = $this->cleanNaziv((string) ($m[2] ?? ''));
            if ($naziv === null) {
                return null;
            }

            $iznos = $this->parseAmount($m[3] ?? null);
            $procenat = isset($m[4]) && $m[4] !== '' ? $this->parseAmount($m[4]) : null;
            if ($procenat !== null && $procenat > 100) {
                $procenat = null;
            }

            if ($iznos !== null && $iznos <= 100 && str_contains($line, '%') && ($m[4] ?? '') === '') {
                $procenat = $iznos;
                $iznos = null;
            }

            if ($iznos !== null && $iznos < 1000 && ! str_contains($line, '%')) {
                $better = $this->extractBestAmountToken($line);
                if ($better !== null && $better > $iznos) {
                    $iznos = $better;
                }
            }

            return [
                'naziv' => $naziv,
                'iznos' => $iznos,
                'procenat' => $procenat,
            ];
        }

        // Bez agresivnog fallback-a na bilo koji red sa brojem (to je pravilo šum).
        return null;
    }

    private function cleanNaziv(string $naziv): ?string
    {
        $naziv = preg_replace('/\s+/u', ' ', $naziv) ?? $naziv;
        $naziv = trim($naziv, " \t-–—:|");
        if ($naziv === '' || mb_strlen($naziv) < 2) {
            return null;
        }
        if (preg_match('/^(?:ukupno|pdv|bez|sa|iznos|vrednost|opis|stranica|page)\b/iu', $naziv)) {
            return null;
        }

        return mb_strtoupper(mb_substr($naziv, 0, 1)).mb_substr($naziv, 1);
    }

    /**
     * Uzmi najverovatniji iznos iz reda (najveći novčani token, ignoriši %).
     */
    private function extractBestAmountToken(string $line): ?float
    {
        $withoutPct = preg_replace('/\d+(?:[,.]\d{1,2})?\s*%/u', ' ', $line) ?? $line;
        if (! preg_match_all(
            '/\d{1,3}(?:[.\s]\d{3})+(?:[,.]\d{1,2})?|\d{4,}(?:[,.]\d{1,2})?|\d+[,.]\d{2}/u',
            $withoutPct,
            $matches
        )) {
            return null;
        }

        $best = null;
        foreach ($matches[0] as $token) {
            $val = $this->parseAmount($token);
            if ($val === null) {
                continue;
            }
            if ($best === null || $val > $best) {
                $best = $val;
            }
        }

        return $best;
    }

    /**
     * Srpski / EU brojevi: 1.234.567,89 | 1 234 567,89 | 1234567,89 | 1.234.567
     */
    private function parseAmount(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return round((float) $raw, 2);
        }

        $s = trim((string) $raw);
        $s = str_replace(["\xc2\xa0", "\xe2\x80\xaf", "'", "’", '`'], '', $s);
        $s = preg_replace('/\s+/u', '', $s) ?? $s;
        $s = preg_replace('/[^\d,.\-]/u', '', $s) ?? $s;
        if ($s === '' || $s === '-' || $s === '.' || $s === ',') {
            return null;
        }

        $hasComma = str_contains($s, ',');
        $hasDot = str_contains($s, '.');

        if ($hasComma && $hasDot) {
            // 1.234.567,89 (SR) ili 1,234,567.89 (US)
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif ($hasComma) {
            // 1234567,89 ili 1,234,567 (US hiljade) ili 12,5
            if (preg_match('/^\d{1,3}(,\d{3})+$/', $s)) {
                $s = str_replace(',', '', $s);
            } else {
                $s = str_replace(',', '.', $s);
            }
        } elseif ($hasDot) {
            // 1.234.567 (SR hiljade) ili 1234567.89 ili 12.5
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
                $s = str_replace('.', '', $s);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+(\.\d{1,2})$/', $s)) {
                // OCR: 1.234.567.89 → hiljade + decimalna tačka
                $s = preg_replace('/\.(?=\d{3}(\.|$))/', '', $s) ?? $s;
            } elseif (substr_count($s, '.') > 1) {
                $parts = explode('.', $s);
                $dec = array_pop($parts);
                if (strlen($dec) <= 2) {
                    $s = implode('', $parts).'.'.$dec;
                } else {
                    $s = implode('', $parts).$dec;
                }
            }
            // inače: jedan decimalni separator (12.5 / 1234567.89) — ostavi
        }

        if (! is_numeric($s)) {
            return null;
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
{"stavke":[{"naziv":"ARHITEKTONSKI RADOVI","iznos":1234567.89,"procenat":null}]}
Pravila:
- samo stavke ZAVRŠNE rekapitulacije (discipline / vrste radova), NE članove ugovora, NE predmer pozicije, NE napomene
- maksimalno ~15–20 redova discipline
- IZNOS: broj u JSON-u sa decimalnom TAČKOM, BEZ hiljadnih separatora
  primer: tekst "1.234.567,89" ili "1 234 567,89" → 1234567.89
  primer: tekst "1.234.567" → 1234567
- NE mešaj hiljadnu tačku sa decimalom (1.234.567 NIJE 1.234)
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
            if (is_string($iznos)) {
                $iznos = $this->parseAmount($iznos);
            } elseif (is_numeric($iznos)) {
                $iznos = round((float) $iznos, 2);
            } else {
                $iznos = null;
            }
            if (is_string($proc)) {
                $proc = $this->parseAmount($proc);
            } elseif (is_numeric($proc)) {
                $proc = round((float) $proc, 2);
            } else {
                $proc = null;
            }
            $out[] = [
                'naziv' => $naziv,
                'iznos' => $iznos,
                'procenat' => $proc !== null ? min(100.0, $proc) : null,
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
