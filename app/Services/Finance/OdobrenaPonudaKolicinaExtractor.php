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
                    'rows' => $rows,
                    'method' => 'excel',
                    'source' => $label,
                    'filename' => $file->filename,
                ];
            }

            if ($ext === 'pdf') {
                $parsed = $this->fromPdf($localPath);

                return [
                    'rows' => $parsed['rows'],
                    'method' => $parsed['method'],
                    'source' => $label,
                    'filename' => $file->filename,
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
        // Preskoči zbirne / naslovne redove
        if ($opis !== null && preg_match('/^(?:ukupno|rekapitulacija|suma|sveukupno)\b/iu', $opis)) {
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
        $text = $this->resolvePdfText($path);
        if ($text === '') {
            throw new \RuntimeException(
                $this->ocr->enabled()
                    ? 'PaddleOCR / PDF nije vratio tekst iz odobrene ponude.'
                    : PaddleOcrException::disabled()->getMessage()
            );
        }

        $heuristic = $this->parsePdfHeuristically($text);
        if (count($heuristic) >= 3) {
            return ['rows' => $heuristic, 'method' => 'pdf-heuristic'];
        }

        try {
            $ai = $this->parsePdfWithOllama($text);
            if (count($ai) >= max(1, count($heuristic))) {
                return ['rows' => $ai, 'method' => 'pdf-ollama'];
            }
        } catch (\Throwable $e) {
            Log::warning('Odobrena ponuda PDF Ollama parse failed', ['error' => $e->getMessage()]);
            if ($heuristic === []) {
                throw new \RuntimeException(
                    'Nije moguće izvući količine iz PDF ponude. '
                    .'Heuristika prazna, AI: '.$e->getMessage()
                );
            }
        }

        if ($heuristic === []) {
            throw new \RuntimeException('U PDF ponudi nisu pronađene stavke sa količinama. Proveri da li je predmer / specifikacija.');
        }

        return ['rows' => $heuristic, 'method' => 'pdf-heuristic'];
    }

    private function resolvePdfText(string $path): string
    {
        $native = '';
        try {
            $native = $this->pdf->extractNativeOnly($path);
        } catch (\Throwable $e) {
            Log::warning('Odobrena ponuda: native PDF extract failed', ['error' => $e->getMessage()]);
        }

        $minChars = (int) config('ai.paddleocr.min_chars', 80);
        if (mb_strlen($native) >= max(500, $minChars * 4)) {
            return $native;
        }

        if (! $this->ocr->enabled()) {
            if ($native !== '') {
                return $native;
            }
            throw PaddleOcrException::disabled();
        }

        try {
            $ocr = $this->ocr->ocrFile($path, basename($path), [
                'max_pages' => min(40, (int) config('ai.paddleocr.max_pages', 40)),
                'from_end' => false,
                'dpi' => (int) config('ai.paddleocr.dpi', 150),
            ]);
            $ocrText = trim((string) ($ocr['text'] ?? ''));
            if ($ocrText === '') {
                if ($native !== '') {
                    return $native;
                }
                throw PaddleOcrException::emptyResult();
            }

            return $native !== '' && ! str_contains($ocrText, $native)
                ? trim($native."\n\n".$ocrText)
                : $ocrText;
        } catch (PaddleOcrException $e) {
            if ($native !== '') {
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
        $lines = preg_split('/\n+/u', str_replace(["\r\n", "\r"], "\n", $text)) ?: [];
        $out = [];
        $jmList = 'm2|m3|m²|m³|kom|kom\.|kg|t|m|jm|set|pauš|paus|ls|h|sat';

        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');
            if ($line === '' || mb_strlen($line) < 5 || mb_strlen($line) > 220) {
                continue;
            }
            if (preg_match('/^(?:ukupno|rekapitulacija|pdv|stranica|page)\b/iu', $line)) {
                continue;
            }

            // npr. "1.2.3 Opis radova m2 125,50" ili "A.01 Opis kom 10"
            if (! preg_match(
                '/^(?:([A-Za-z0-9][\w.\-\/]{0,24})\s+)?(.+?)\s+('.$jmList.')\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)\s*$/iu',
                $line,
                $m
            )) {
                continue;
            }

            $kolicina = $this->parseQuantity($m[4] ?? null);
            if ($kolicina === null || $kolicina <= 0) {
                continue;
            }
            $opis = trim((string) ($m[2] ?? ''));
            if ($opis === '' || mb_strlen($opis) < 2) {
                continue;
            }

            $out[] = [
                'sifra' => $this->strOrNull($m[1] ?? null),
                'opis' => mb_substr($opis, 0, 1000),
                'jedinica' => $this->strOrNull($m[3] ?? null),
                'kolicina' => $kolicina,
            ];
            if (count($out) >= 500) {
                break;
            }
        }

        return $this->uniqueRows($out);
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function parsePdfWithOllama(string $text): array
    {
        $chunk = mb_substr($text, 0, 14000);
        $prompt = <<<'PROMPT'
Iz teksta ODOBRENE PONUDE / predmera izvuci stavke sa količinama.
Vrati ISKLJUČIVO JSON:
{"stavke":[{"sifra":"1.2.1","opis":"Betoniranje ploče","jedinica":"m2","kolicina":125.5}]}
Pravila:
- samo pozicije radova sa količinom > 0
- kolicina kao broj (decimalna TAČKA, bez hiljadnih separatora): "1.250,50" → 1250.5
- jedinica: m2, m3, kom, kg, m, ...
- NE uključuj UKUPNO / PDV / rekapitulaciju cena bez količine
- ako nema stavki: {"stavke":[]}
PROMPT;

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => 'Ti si parser predmera / ponuda. Odgovaraj samo JSON-om.'],
            ['role' => 'user', 'content' => $prompt."\n\nTEKST:\n".$chunk],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.1,
            'num_predict' => 2500,
            'max_context_chars' => 16000,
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

    private function strOrNull(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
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
