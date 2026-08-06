<?php

namespace App\Services\Finance;

use App\Http\Adapter\ProjectStorage;
use App\Models\PlanUgovaranjaFile;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use App\Services\Predmer\PredmerExcelReader;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Iz odobrene ponude (Excel/PDF) izvuci redove za praćenje količina (ugovor_gk_kolicinas).
 */
class OdobrenaPonudaKolicinaExtractor
{
    public function __construct(
        private readonly ProjectStorage $projectStorage,
        private readonly PredmerExcelReader $excel,
        private readonly PdfTextExtractor $pdf,
        private readonly PaddleOcrClient $ocr,
        private readonly OllamaChatService $ollama,
    ) {}

    /**
     * @return array{
     *   rows: list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>,
     *   method: string,
     *   source: string,
     *   filename: ?string
     * }
     */
    public function extractForUgovor(Project $project, UgovorPodizvodjac $ugovor): array
    {
        $file = $this->resolveOdobrenaFile($ugovor);
        if (! $file) {
            throw new \RuntimeException('Ugovor nema povezanu odobrenu ponudu. Prvo je poveži na planu podugovaranja.');
        }

        [$localPath, $ext, $label] = $this->downloadToTemp($project, $file);

        try {
            if (in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                $rows = $this->fromExcel($localPath);
                if ($rows === []) {
                    throw new \RuntimeException('Iz Excel ponude nije pročitana nijedna stavka sa količinom (očekujem kolone opis / JM / količina).');
                }

                return [
                    'rows' => $this->sanitizeRows($rows),
                    'method' => 'excel',
                    'source' => $this->utf8($label),
                    'filename' => $this->utf8($file->filename),
                ];
            }

            if ($ext === 'pdf') {
                $parsed = $this->fromPdf($localPath);

                return [
                    'rows' => $this->sanitizeRows($parsed['rows']),
                    'method' => $parsed['method'],
                    'source' => $this->utf8($label),
                    'filename' => $this->utf8($file->filename),
                ];
            }

            throw new \RuntimeException(
                'Format fajla .'.$ext.' nije podržan za uvoz količina. Koristi PDF ili Excel (.xlsx / .xls).'
            );
        } finally {
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    private function resolveOdobrenaFile(UgovorPodizvodjac $ugovor): ?PlanUgovaranjaFile
    {
        $id = (int) ($ugovor->odobrena_ponuda_file_id ?? 0);
        if ($id <= 0) {
            return null;
        }

        return PlanUgovaranjaFile::query()
            ->whereKey($id)
            ->where('type', 'odobrena_ponuda')
            ->first();
    }

    /**
     * @return array{0: string, 1: string, 2: string} path, ext, source label
     */
    private function downloadToTemp(Project $project, PlanUgovaranjaFile $file): array
    {
        $googleId = trim((string) ($file->google_file_id ?? ''));
        $filename = trim((string) ($file->filename ?? ''));

        if ($googleId !== '') {
            $guessExt = $this->guessExtension($filename) ?: 'pdf';
            $path = $this->projectStorage->downloadGoogleFileIdToTemp($project, $googleId, $guessExt);

            return [$path, $this->guessExtension($path) ?: $guessExt, 'drive:'.$googleId];
        }

        if ($filename === '') {
            throw new \RuntimeException('Odobrena ponuda nema Drive ID ni lokalni fajl.');
        }

        // lokalni upload: odobrene-ponude/{projectId}/...
        $relative = ltrim(str_replace('\\', '/', $filename), '/');
        $publicPath = Storage::disk('public')->path($relative);
        if (! is_file($publicPath)) {
            $alt = public_path('storage/'.$relative);
            if (is_file($alt)) {
                $publicPath = $alt;
            }
        }
        if (! is_file($publicPath)) {
            throw new \RuntimeException('Lokalni fajl odobrene ponude nije pronađen: '.$relative);
        }

        $ext = $this->guessExtension($publicPath) ?: 'bin';
        $tmp = sys_get_temp_dir().'/odobrena_ponuda_'.uniqid('', true).'.'.$ext;
        if (! @copy($publicPath, $tmp)) {
            throw new \RuntimeException('Neuspelo kopiranje lokalne odobrene ponude.');
        }

        return [$tmp, $ext, 'local:'.$relative];
    }

    private function guessExtension(string $pathOrName): string
    {
        $ext = strtolower(pathinfo($pathOrName, PATHINFO_EXTENSION));

        return preg_replace('/[^a-z0-9]/', '', $ext) ?? '';
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function fromExcel(string $path): array
    {
        $raw = $this->excel->readFile($path);
        $out = [];
        foreach ($raw as $item) {
            $cells = $item['cells'] ?? [];
            if (! is_array($cells)) {
                continue;
            }
            $row = $this->mapCellsToRow($cells);
            if ($row !== null) {
                $out[] = $row;
            }
        }

        return $this->uniqueRows($out);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}|null
     */
    private function mapCellsToRow(array $cells): ?array
    {
        $sifra = $this->strOrNull($cells['poz'] ?? $cells['redni_broj'] ?? $cells['sifra'] ?? $cells['rb'] ?? null);
        $opis = $this->strOrNull($cells['opis'] ?? $cells['opis_aktivnosti'] ?? $cells['naziv'] ?? null);
        $jedinica = $this->strOrNull($cells['jm'] ?? $cells['jedinica'] ?? $cells['jedinica_mere'] ?? $cells['j_m'] ?? null);
        $kolicina = $this->parseQuantity($cells['kolicina'] ?? $cells['kol'] ?? null);

        if ($opis === null && $sifra === null) {
            return null;
        }
        if ($kolicina === null || $kolicina <= 0) {
            return null;
        }
        if ($opis !== null && preg_match('/^(?:ukupno|rekapitulacija|suma|sveukupno)\b/iu', $opis)) {
            return null;
        }

        $jmNorm = $jedinica !== null
            ? mb_strtolower(str_replace([' ', 'm²', 'm³'], ['', 'm2', 'm3'], $jedinica))
            : '';
        $hasSifra = $sifra !== null && (bool) preg_match('/^(?:\d+(?:\.\d+){1,4}|[A-Za-z]\d{0,3}(?:[.\-\/]\d+){0,3})$/u', $sifra);

        // Excel često ima JM — primeni isti filter kao za PDF (odbaci cene/dimenzije ako se pojave).
        if ($opis !== null && $jmNorm !== '') {
            if (! $this->isPlausiblePredmerRow($sifra, $opis, $jmNorm, $kolicina, $hasSifra)) {
                return null;
            }
        } elseif ($opis !== null && $this->lineIsNoise($opis.' '.($sifra ?? ''))) {
            return null;
        }

        return [
            'sifra' => $sifra !== null ? mb_substr($sifra, 0, 100) : null,
            'opis' => $opis !== null ? mb_substr($opis, 0, 1000) : null,
            'jedinica' => $jedinica !== null ? mb_substr($jedinica, 0, 50) : null,
            'kolicina' => $kolicina,
        ];
    }

    /**
     * @return array{rows: list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>, method: string}
     */
    private function fromPdf(string $path): array
    {
        $text = $this->utf8($this->resolvePdfText($path));
        $chars = mb_strlen($text);
        if ($text === '') {
            throw new \RuntimeException(
                $this->ocr->enabled()
                    ? 'PaddleOCR / PDF nije vratio tekst iz odobrene ponude.'
                    : PaddleOcrException::disabled()->getMessage()
            );
        }

        Log::info('Odobrena ponuda PDF tekst spreman', ['chars' => $chars]);

        $heuristic = $this->parsePdfHeuristically($text);
        if (count($heuristic) >= 1) {
            // Dovoljno za uvoz; Ollama kao pojačanje samo ako je heuristika slaba.
            if (count($heuristic) >= 5) {
                return ['rows' => $heuristic, 'method' => 'pdf-heuristic'];
            }
        }

        $ollamaError = null;
        try {
            $ai = $this->parsePdfWithOllama($text);
            if (count($ai) > count($heuristic)) {
                return ['rows' => $ai, 'method' => 'pdf-ollama'];
            }
            if ($ai !== [] && $heuristic === []) {
                return ['rows' => $ai, 'method' => 'pdf-ollama'];
            }
        } catch (\Throwable $e) {
            $ollamaError = $e->getMessage();
            Log::warning('Odobrena ponuda PDF Ollama parse failed', ['error' => $ollamaError]);
        }

        if ($heuristic !== []) {
            return ['rows' => $heuristic, 'method' => 'pdf-heuristic'];
        }

        $preview = $this->utf8(mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 180));
        $hint = $ollamaError
            ? ' AI (Ollama): '.$this->utf8($ollamaError)
            : ' AI nije vratio stavke (proveri OLLAMA_BASE_URL).';

        throw new \RuntimeException(
            'U PDF ponudi nisu pronađene stavke sa količinama (tekst '.$chars.' znakova). '
            .'Očekujem redove tipa: šifra · opis · JM · količina.'
            .$hint
            .' Uvodak teksta: '.$preview
        );
    }

    private function resolvePdfText(string $path): string
    {
        $native = '';
        try {
            $native = trim($this->pdf->extractNativeOnly($path));
        } catch (\Throwable $e) {
            Log::warning('Odobrena ponuda: native PDF extract failed', ['error' => $e->getMessage()]);
        }

        // Za ponude/predmere često je sken — OCR uvek kad je uključen (native često samo naslovnica).
        if (! $this->ocr->enabled()) {
            if ($native !== '') {
                return $native;
            }
            throw PaddleOcrException::disabled();
        }

        try {
            $ocr = $this->ocr->ocrFile($path, basename($path), [
                'max_pages' => min(60, max(40, (int) config('ai.paddleocr.max_pages', 40))),
                'from_end' => false,
                'dpi' => max(150, (int) config('ai.paddleocr.dpi', 150)),
            ]);
            $ocrText = trim((string) ($ocr['text'] ?? ''));

            if ($ocrText === '') {
                if ($native !== '') {
                    return $native;
                }
                throw PaddleOcrException::emptyResult();
            }

            // Spoji: OCR je primarni; native doda ako unosi nešto novo.
            if ($native !== '' && mb_strlen($native) > 80 && ! str_contains($ocrText, mb_substr($native, 0, 80))) {
                return trim($ocrText."\n\n".$native);
            }

            return $ocrText;
        } catch (PaddleOcrException $e) {
            if ($native !== '') {
                Log::warning('Odobrena ponuda OCR fail, native fallback', ['error' => $e->getMessage()]);

                return $native;
            }
            throw $e;
        }
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function parsePdfHeuristically(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $rawLines = preg_split('/\n+/u', $normalized) ?: [];
        $lines = [];
        foreach ($rawLines as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');
            $line = str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $line);
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        // Spoji prelomljen opis: linija bez broja + sledeća koja liči na "JM količina"
        $merged = [];
        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            $next = $lines[$i + 1] ?? null;
            if (
                $next !== null
                && ! $this->lineHasQuantityTail($line)
                && $this->lineLooksLikeJmQty($next)
                && mb_strlen($line) >= 3
                && mb_strlen($line) <= 160
            ) {
                $merged[] = trim($line.' '.$next);
                $i++;
                continue;
            }
            $merged[] = $line;
        }

        $out = [];
        foreach ($merged as $line) {
            if (mb_strlen($line) < 8 || mb_strlen($line) > 220) {
                continue;
            }
            if ($this->lineIsNoise($line)) {
                continue;
            }

            $parsed = $this->parsePdfQuantityLine($line);
            if ($parsed === null) {
                continue;
            }
            $out[] = $parsed;
            if (count($out) >= 500) {
                break;
            }
        }

        return $this->uniqueRows($out);
    }

    private function jmPattern(): string
    {
        // Bez golog "m" — OCR ga meša sa cenama/dimenzijama ("27,825.00 € … m").
        return '(?:m2|m3|m²|m³|m\s*2|m\s*3|kom\.?|komad|kg|t|set|kpl|pau[sš]|paus\.?|ls|h|sat|l|lit|m1|fm|jm)';
    }

    private function lineIsNoise(string $line): bool
    {
        if (preg_match('/(?:telefon|tel\.?|fax|e-?mail|www\.|http|@|\+381|\bEUR\b|\bRSD\b|€|₤|¢)/iu', $line)) {
            return true;
        }
        // Dimenzije: 125.55m X 52.7m
        if (preg_match('/\d+(?:[.,]\d+)?\s*m\s*[x×X]\s*\d+/u', $line)) {
            return true;
        }
        if (preg_match('/\b(?:ukupna\s+povr[sš]ina|raster|svetla\s+visina|du[zž]in[ae]|osnovn[ae]\s+dimenz)/iu', $line)) {
            return true;
        }
        if (preg_match('/^(?:ukupno|rekapitulacija|pdv|stranica|page|bez\s+pdv|sa\s+pdv|napomena|pozicija|opis|koli[cč]ina|jed\.?\s*mere|cena|iznos)\b/iu', $line)) {
            return true;
        }
        // Samo novčani iznos
        if (preg_match('/^\s*[\d.,\s]+\s*(?:€|EUR|RSD|din\.?)?\s*$/iu', $line)) {
            return true;
        }

        return false;
    }

    private function lineLooksLikeJmQty(string $line): bool
    {
        $jm = $this->jmPattern();

        return (bool) preg_match(
            '/^'.$jm.'\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)\s*$/iu',
            trim($line)
        ) || (bool) preg_match(
            '/^((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)\s+'.$jm.'\s*$/iu',
            trim($line)
        );
    }

    private function lineHasQuantityTail(string $line): bool
    {
        $jm = $this->jmPattern();

        return (bool) preg_match(
            '/\b'.$jm.'\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)\s*$/iu',
            $line
        );
    }

    /**
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}|null
     */
    private function parsePdfQuantityLine(string $line): ?array
    {
        $jm = $this->jmPattern();
        $num = '((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)';
        // Šifra pozicije predmera: 1.2.3 / 01.02 / A.1 / AB-12 — ne "125.55" kao dimenzija
        $sifra = '(\d+(?:\.\d+){1,4}|[A-Za-z]\d{0,3}(?:[.\-\/]\d+){0,3})';

        // A) šifra opis JM količina  (najpouzdanije)
        if (preg_match(
            '/^'.$sifra.'\s+(.+?)\s+('.$jm.')\s+'.$num.'\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow($m[1] ?? null, $m[2] ?? '', $m[3] ?? null, $m[4] ?? null, true);
        }

        // B) opis JM količina — samo ako opis liči na radove (bez dimenzija/cena)
        if (preg_match(
            '/^(.{10,}?)\s+('.$jm.')\s+'.$num.'\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow(null, $m[1] ?? '', $m[2] ?? null, $m[3] ?? null, false);
        }

        // C) šifra opis količina JM
        if (preg_match(
            '/^'.$sifra.'\s+(.+?)\s+'.$num.'\s+('.$jm.')\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow($m[1] ?? null, $m[2] ?? '', $m[4] ?? null, $m[3] ?? null, true);
        }

        return null;
    }

    /**
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}|null
     */
    private function buildQtyRow(mixed $sifra, string $opis, mixed $jm, mixed $qtyRaw, bool $hasSifra = false): ?array
    {
        $opis = trim(preg_replace('/\s+/u', ' ', $opis) ?? '');
        $opis = trim($opis, " \t-–—:|");
        $opis = $this->utf8($opis);
        if ($opis === '' || mb_strlen($opis) < 4) {
            return null;
        }

        $jedinica = $this->strOrNull($jm);
        if ($jedinica === null) {
            return null;
        }
        $jedinica = mb_strtolower(str_replace(' ', '', $jedinica));
        $jedinica = str_replace(['m²', 'm³'], ['m2', 'm3'], $jedinica);

        $kolicina = $this->parseQuantity($qtyRaw);
        if ($kolicina === null || $kolicina <= 0 || $kolicina > 1_000_000) {
            return null;
        }

        if (! $this->isPlausiblePredmerRow($sifra, $opis, $jedinica, $kolicina, $hasSifra)) {
            return null;
        }

        return [
            'sifra' => ($s = $this->strOrNull($sifra)) !== null ? mb_substr($s, 0, 100) : null,
            'opis' => mb_substr($opis, 0, 1000),
            'jedinica' => mb_substr($jedinica, 0, 50),
            'kolicina' => $kolicina,
        ];
    }

    private function isPlausiblePredmerRow(mixed $sifra, string $opis, string $jedinica, float $kolicina, bool $hasSifra): bool
    {
        $combined = mb_strtolower($opis.' '.((string) $sifra));

        if (preg_match('/(?:telefon|tel\.?|€|eur|rsd|din\.?|₤|¢|\+381|www\.|@)/iu', $combined)) {
            return false;
        }
        if (preg_match('/\d+(?:[.,]\d+)?\s*m\s*[x×X]\s*\d+/u', $combined)) {
            return false;
        }
        if (preg_match('/\b(?:ukupn[ao]|suma|rekapitulacija|pdv|povr[sš]ina\s+objekta|raster|svetla\s+visina|du[zž]in)/iu', $combined)) {
            return false;
        }
        // Opis mora imati slova (ne samo brojeve/simbole)
        if (! preg_match('/[a-zA-ZčćžšđČĆŽŠĐ]{3,}/u', $opis)) {
            return false;
        }
        // Cena kao "opis"
        if (preg_match('/^\s*[\d.,]+\s*(?:€|eur)?\s*$/iu', $opis)) {
            return false;
        }
        // Bez šifre traži tipične reči radova ili duži opis
        if (! $hasSifra) {
            $looksLikeWork = (bool) preg_match(
                '/\b(?:radov|monta[zž]|beton|armir|instal|kabl|cevov|izolac|malter|farba|fasad|krov|temelj|iskop|asfalt|čelik|celik|lim|prozor|vrata|podn|zidar|tesar|molersk|hidro|elektro|ma[sš]insk)/iu',
                $opis
            );
            if (! $looksLikeWork && mb_strlen($opis) < 18) {
                return false;
            }
        }
        // Goli "m" više nije u JM listi; m2/m3/kom OK
        if (! preg_match('/^(?:m2|m3|kom|komad|kg|t|set|kpl|paus|pauš|ls|h|sat|l|lit|m1|fm|jm)$/iu', $jedinica)) {
            return false;
        }

        return true;
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function parsePdfWithOllama(string $text): array
    {
        $chunk = $this->pickDenseQuantityChunk($text, 16000);
        $prompt = <<<'PROMPT'
Iz teksta ODOBRENE PONUDE / predmera izvuci SAMO stavke radova (pozicije predmera) sa količinama.
Vrati ISKLJUČIVO JSON:
{"stavke":[{"sifra":"1.2.1","opis":"Betoniranje ploče","jedinica":"m2","kolicina":125.5}]}
STROGO ISKLJUČI:
- telefone, adrese, kontakte
- dimenzije objekta (npr. 125m x 52m, raster, svetla visina, ukupna površina)
- cene u EUR/RSD (€), jedinične cene, ukupne cene
- rekapitulaciju / PDV / UKUPNO
- naslove bez količine
Uključi samo redove tipa: šifra pozicije + opis radova + JM (m2/m3/kom/kg…) + količina.
kolicina: broj sa decimalnom TAČKOM, bez hiljadnih separatora ("1.250,50" → 1250.5).
Ako nema pravih stavki: {"stavke":[]}
PROMPT;

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => 'Ti si strogi parser predmera. Odgovaraj samo JSON-om. Nikad ne vraćaj cene ni dimenzije objekta.'],
            ['role' => 'user', 'content' => $prompt."\n\nTEKST:\n".$chunk],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.05,
            'num_predict' => 4000,
            'max_context_chars' => 18000,
        ]);

        $json = json_decode($raw, true);
        if (! is_array($json) && preg_match('/\{.*\}/s', $raw, $m)) {
            $json = json_decode($m[0], true);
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
            $mapped = $this->mapCellsToRow([
                'poz' => $row['sifra'] ?? $row['poz'] ?? null,
                'opis' => $row['opis'] ?? $row['naziv'] ?? null,
                'jm' => $row['jedinica'] ?? $row['jm'] ?? null,
                'kolicina' => $row['kolicina'] ?? $row['qty'] ?? null,
            ]);
            if ($mapped !== null) {
                $out[] = $mapped;
            }
        }

        return $this->uniqueRows($out);
    }

    private function pickDenseQuantityChunk(string $text, int $maxChars): string
    {
        $len = mb_strlen($text);
        if ($len <= $maxChars) {
            return $text;
        }

        // Izaberi prozor sa najviše brojeva (predmer tabela).
        $window = $maxChars;
        $step = (int) max(500, floor($window / 4));
        $bestStart = 0;
        $bestScore = -1;
        for ($start = 0; $start + (int) ($window * 0.5) < $len; $start += $step) {
            $slice = mb_substr($text, $start, $window);
            $score = preg_match_all('/\d+([.,]\d+)?/u', $slice) ?: 0;
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestStart = $start;
            }
        }

        return mb_substr($text, $bestStart, $window);
    }

    private function strOrNull(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim($this->utf8((string) $v));

        return $s === '' ? null : $s;
    }

    /**
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function sanitizeRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'sifra' => $this->strOrNull($row['sifra'] ?? null),
                'opis' => $this->strOrNull($row['opis'] ?? null),
                'jedinica' => $this->strOrNull($row['jedinica'] ?? null),
                'kolicina' => (float) ($row['kolicina'] ?? 0),
            ];
        }

        return $out;
    }

    private function utf8(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (mb_check_encoding($value, 'UTF-8')) {
            // Ukloni nevažeće sekvence koje ponekad prođu check
            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

            return is_string($clean) ? $clean : $value;
        }

        $converted = @mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252, ISO-8859-2');
        if (is_string($converted) && $converted !== '') {
            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $converted);

            return is_string($clean) ? $clean : $converted;
        }

        $fallback = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($fallback) ? $fallback : '';
    }

    private function parseQuantity(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return round((float) $raw, 4);
        }

        $s = trim((string) $raw);
        $s = str_replace(["\xc2\xa0", ' '], '', $s);
        $s = preg_replace('/[^\d,.\-]/u', '', $s) ?? $s;
        if ($s === '' || $s === '-' || $s === '.' || $s === ',') {
            return null;
        }

        $hasComma = str_contains($s, ',');
        $hasDot = str_contains($s, '.');
        if ($hasComma && $hasDot) {
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif ($hasComma) {
            if (preg_match('/^\d{1,3}(,\d{3})+$/', $s)) {
                $s = str_replace(',', '', $s);
            } else {
                $s = str_replace(',', '.', $s);
            }
        } elseif ($hasDot && preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        }

        if (! is_numeric($s)) {
            return null;
        }

        return round((float) $s, 4);
    }

    /**
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function uniqueRows(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim(($row['sifra'] ?? '').'|'.($row['opis'] ?? '').'|'.($row['jedinica'] ?? '')));
            if ($key === '|' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }

        return $out;
    }
}
