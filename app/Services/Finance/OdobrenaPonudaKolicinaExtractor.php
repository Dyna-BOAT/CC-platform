<?php

namespace App\Services\Finance;

use App\Http\Adapter\ProjectStorage;
use App\Models\PlanUgovaranjaFile;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use App\Services\DocumentAi\BoqOpisNormalizer;
use App\Services\Predmer\PredmerExcelReader;
use App\Support\PredmerSifra;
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
        private readonly ?BoqOpisNormalizer $opisNormalizer = null,
    ) {}

    private function opisNorm(): BoqOpisNormalizer
    {
        return $this->opisNormalizer ?? new BoqOpisNormalizer;
    }

    /**
     * PDF kandidat za „Napravi tabelu pozicija” (prvi PDF / non-excel).
     *
     * @return array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}|null
     */
    public function firstPdfCandidate(UgovorPodizvodjac $ugovor): ?array
    {
        $candidates = $this->collectOdobrenaCandidates($ugovor);
        foreach ($candidates as $c) {
            if (self::candidateKind($c) === 'pdf') {
                return $c;
            }
        }
        foreach ($candidates as $c) {
            if (self::candidateKind($c) !== 'excel') {
                return $c;
            }
        }

        return $candidates[0] ?? null;
    }

    /**
     * @param  array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}  $candidate
     * @return array{0: string, 1: string, 2: string}
     */
    public function downloadCandidatePublic(Project $project, array $candidate): array
    {
        return $this->downloadCandidate($project, $candidate);
    }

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
        $candidates = $this->collectOdobrenaCandidates($ugovor);
        if ($candidates === []) {
            throw new OdobrenaPonudaExtractException(
                'Nema odobrene ponude za ovog kooperanta. Poveži Excel (.xlsx) na planu podugovaranja.',
                'missing',
                null
            );
        }

        return $this->extractFromCandidates($project, $candidates);
    }

    /**
     * Excel stavke iz odobrenog dokumenta ponude (korak posle odobrenja, pre ugovora).
     *
     * @return array{rows: list<array<string, mixed>>, method: string, source: string, filename: ?string, ponuda: array<string, mixed>}
     */
    public function extractForPonudaDokument(Project $project, PonudaDokument $doc): array
    {
        $gid = trim((string) ($doc->google_file_id ?? ''));
        $filename = trim((string) ($doc->filename ?? ''));
        if ($gid === '' && $filename === '') {
            throw new OdobrenaPonudaExtractException(
                'Odobrena ponuda nema fajl. Uploaduj Excel (.xlsx) na dokument ponude.',
                'missing',
                null
            );
        }

        return $this->extractFromCandidates($project, [[
            'filename' => $filename !== '' ? $filename : 'odobrena ponuda',
            'google_file_id' => $gid !== '' ? $gid : null,
            'local_filename' => $gid === '' ? $filename : null,
            'label' => 'ponuda_doc:'.$doc->id,
            'id' => (int) $doc->id,
            'mime' => null,
        ]]);
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return array{rows: list<array<string, mixed>>, method: string, source: string, filename: ?string, ponuda: array<string, mixed>}
     */
    public function extractFromCandidates(Project $project, array $candidates): array
    {
        $candidates = $this->enrichCandidatesFromDrive($project, $candidates);
        $candidates = self::sortCandidatesExcelFirst($candidates);
        $sawExcel = false;
        $firstMeta = $this->ponudaMeta($candidates[0]);

        foreach ($candidates as $candidate) {
            $kind = self::candidateKind($candidate);
            if ($kind === 'excel') {
                $sawExcel = true;
            }
            try {
                $result = $this->tryExtractExcel($project, $candidate);
                if ($result !== null) {
                    $result['ponuda'] = $this->ponudaMeta($candidate);

                    return $result;
                }
            } catch (OdobrenaPonudaExtractException $e) {
                throw $e;
            } catch (\Throwable $e) {
                if ($kind === 'excel' || $this->looksCorrupt($e)) {
                    throw new OdobrenaPonudaExtractException(
                        'Excel odobrene ponude je oštećen ili se ne može otvoriti'
                            .($candidate['filename'] ? ' ('.$candidate['filename'].')' : '')
                            .': '.$e->getMessage(),
                        'corrupt',
                        $this->ponudaMeta($candidate),
                        $e
                    );
                }
            }
        }

        if ($sawExcel) {
            throw new OdobrenaPonudaExtractException(
                'Excel odobrene ponude je pronađen, ali nema stavki sa količinom (očekujem kolone opis / JM / količina).',
                'empty',
                $firstMeta
            );
        }

        throw new OdobrenaPonudaExtractException(
            'Odobrena ponuda je PDF (nije Excel). Koristi „Napravi tabelu pozicija” ili ponovo „Uvezi iz odobrene ponude” da Document AI pročita stavke.'
                .($firstMeta['filename'] ? ' Fajl: '.$firstMeta['filename'] : ''),
            'not_excel',
            $firstMeta
        );
    }

    /**
     * Podaci za popup (bez preuzimanja fajla).
     *
     * @return array{has_file: bool, filename: ?string, kind: string, url: ?string, google_file_id: ?string}
     */
    public function describeForUgovor(UgovorPodizvodjac $ugovor): array
    {
        $candidates = self::sortCandidatesExcelFirst($this->collectOdobrenaCandidates($ugovor));
        if ($candidates === []) {
            return [
                'has_file' => false,
                'filename' => null,
                'kind' => 'none',
                'url' => null,
                'google_file_id' => null,
            ];
        }

        return $this->ponudaMeta($candidates[0]) + ['has_file' => true];
    }

    /**
     * @param  array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}  $candidate
     * @return array{rows: list<array<string, mixed>>, method: string, source: string, filename: ?string}|null
     */
    private function tryExtractExcel(Project $project, array $candidate): ?array
    {
        [$localPath, $ext, $label] = $this->downloadCandidate($project, $candidate);
        try {
            $ext = $this->sniffExtension($localPath, $ext);
            $localPath = $this->ensureTempExtension($localPath, $ext);
            if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                return null;
            }
            $rows = $this->fromExcel($localPath);
            if ($rows === []) {
                return null;
            }

            return [
                'rows' => $this->sanitizeRows($rows),
                'method' => 'excel',
                'source' => $this->utf8($label),
                'filename' => $this->utf8($candidate['filename'] ?? null),
            ];
        } finally {
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    /**
     * @param  array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}  $candidate
     * @return array{rows: list<array<string, mixed>>, method: string, source: string, filename: ?string}
     */
    private function tryExtractPdf(Project $project, array $candidate): array
    {
        [$localPath, $ext, $label] = $this->downloadCandidate($project, $candidate);
        try {
            $ext = $this->sniffExtension($localPath, $ext);
            $localPath = $this->ensureTempExtension($localPath, $ext);
            if ($ext !== 'pdf') {
                if (in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                    $rows = $this->fromExcel($localPath);
                    if ($rows !== []) {
                        return [
                            'rows' => $this->sanitizeRows($rows),
                            'method' => 'excel',
                            'source' => $this->utf8($label),
                            'filename' => $this->utf8($candidate['filename'] ?? null),
                        ];
                    }
                }
                throw new \RuntimeException('Fajl nije PDF ni Excel: .'.$ext);
            }

            $parsed = $this->fromPdf($localPath);
            $rows = $this->sanitizeRows($parsed['rows'] ?? []);
            if ($rows === []) {
                throw new \RuntimeException('Iz PDF ponude nije pročitana nijedna stavka sa količinom.');
            }

            return [
                'rows' => $rows,
                'method' => $parsed['method'],
                'source' => $this->utf8($label),
                'filename' => $this->utf8($candidate['filename'] ?? null),
            ];
        } finally {
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    /**
     * @return list<array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}>
     */
    private function collectOdobrenaCandidates(UgovorPodizvodjac $ugovor): array
    {
        $out = [];
        $seen = [];

        $add = function (string $filename, ?string $googleId, ?string $localFilename, string $label, int $id = 0) use (&$out, &$seen): void {
            $googleId = trim((string) $googleId);
            $filename = trim($filename);
            $key = $googleId !== '' ? 'g:'.$googleId : 'n:'.mb_strtolower($filename);
            if ($key === 'g:' || $key === 'n:' || isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $out[] = [
                'filename' => $filename !== '' ? $filename : $label,
                'google_file_id' => $googleId !== '' ? $googleId : null,
                'local_filename' => $googleId === '' ? $localFilename : null,
                'label' => $label,
                'id' => $id,
                'mime' => null,
            ];
        };

        $linked = $ugovor->relationLoaded('odobrenaPonudaFile')
            ? $ugovor->odobrenaPonudaFile
            : $this->resolveOdobrenaFile($ugovor);
        if ($linked) {
            $add(
                (string) ($linked->filename ?? ''),
                $linked->google_file_id,
                (string) ($linked->filename ?? ''),
                'ugovor_file:'.$linked->id,
                (int) $linked->id
            );
        }

        $plan = $ugovor->planUgovaranja;
        if ($plan) {
            $plan->loadMissing(['files', 'odobrenaPonuda', 'odobrenaListaPonuda.documents']);
            foreach ($plan->files->sortByDesc('id') as $file) {
                if (($file->type ?? '') !== 'odobrena_ponuda') {
                    continue;
                }
                $add(
                    (string) ($file->filename ?? ''),
                    $file->google_file_id,
                    (string) ($file->filename ?? ''),
                    'plan_file:'.$file->id,
                    (int) $file->id
                );
            }
            $doc = $plan->odobrenaPonuda;
            if ($doc instanceof PonudaDokument) {
                $add(
                    (string) ($doc->filename ?? ''),
                    $doc->google_file_id,
                    null,
                    'plan_doc:'.$doc->id,
                    (int) $doc->id
                );
            }
            foreach ($plan->odobrenaListaPonuda?->documents ?? [] as $listaDoc) {
                if (! $listaDoc instanceof PonudaDokument) {
                    continue;
                }
                $add(
                    (string) ($listaDoc->filename ?? ''),
                    $listaDoc->google_file_id,
                    null,
                    'lista_doc:'.$listaDoc->id,
                    (int) $listaDoc->id
                );
            }
        }

        return $out;
    }

    /**
     * Ime/MIME sa Drive-a (zamena fajla često ostavi staro .pdf u bazi).
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return list<array<string, mixed>>
     */
    private function enrichCandidatesFromDrive(Project $project, array $candidates): array
    {
        foreach ($candidates as &$candidate) {
            $gid = trim((string) ($candidate['google_file_id'] ?? ''));
            if ($gid === '') {
                continue;
            }
            try {
                $meta = $this->projectStorage->getDriveFileMeta($project, $gid);
                if (($meta['name'] ?? '') !== '') {
                    $candidate['filename'] = $meta['name'];
                }
                $candidate['mime'] = $meta['mime'] ?: null;
            } catch (\Throwable) {
                // ostaje ime iz baze
            }
        }
        unset($candidate);

        return $candidates;
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return array{filename: ?string, kind: string, url: ?string, google_file_id: ?string}
     */
    public function ponudaMeta(array $candidate): array
    {
        $gid = trim((string) ($candidate['google_file_id'] ?? ''));
        $filename = trim((string) ($candidate['filename'] ?? ''));
        $local = trim((string) ($candidate['local_filename'] ?? ''));
        $url = null;
        if ($gid !== '') {
            $url = 'https://drive.google.com/file/d/'.$gid.'/view';
        } elseif ($local !== '') {
            $rel = ltrim(str_replace('\\', '/', $local), '/');
            $url = asset('storage/'.$rel);
        }

        return [
            'filename' => $filename !== '' ? $filename : null,
            'kind' => self::candidateKind($candidate),
            'url' => $url,
            'google_file_id' => $gid !== '' ? $gid : null,
        ];
    }

    private function looksCorrupt(\Throwable $e): bool
    {
        $msg = mb_strtolower($e->getMessage());

        return (bool) preg_match('/zip|ole|corrupt|cannot be loaded|not a valid|crc|unrecognized/i', $msg);
    }

    /**
     * @param  list<array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}>  $candidates
     * @return list<array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}>
     */
    public static function sortCandidatesExcelFirst(array $candidates): array
    {
        usort($candidates, function (array $a, array $b) {
            $pa = self::candidatePriority($a);
            $pb = self::candidatePriority($b);
            if ($pa !== $pb) {
                return $pb <=> $pa;
            }

            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        return array_values($candidates);
    }

    public static function candidateKind(array $candidate): string
    {
        $mime = strtolower((string) ($candidate['mime'] ?? ''));
        if ($mime !== '') {
            if (str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel')) {
                return 'excel';
            }
            if (str_contains($mime, 'pdf')) {
                return 'pdf';
            }
        }

        return self::filenameKind((string) ($candidate['filename'] ?? ''));
    }

    public static function candidatePriority(array $candidate): int
    {
        $filename = (string) ($candidate['filename'] ?? '');
        $base = self::filenamePriority($filename);
        $kind = self::candidateKind($candidate);
        $fileKind = self::filenameKind($filename);
        if ($kind === 'excel' && $fileKind !== 'excel') {
            $base += 100;
        }

        return $base;
    }

    public static function filenameKind(string $filename): string
    {
        $n = mb_strtolower($filename);
        $ext = self::extensionFromName($filename);
        if (in_array($ext, ['xlsx', 'xls', 'xlsm', 'csv'], true)) {
            return 'excel';
        }
        if ($ext === 'pdf' || str_ends_with($n, '.pdf')) {
            return 'pdf';
        }
        if (preg_match('/predmer|\.xlsx|\.xls\b/u', $n)) {
            return 'excel';
        }

        return 'unknown';
    }

    public static function filenamePriority(string $filename): int
    {
        $kind = self::filenameKind($filename);
        $n = mb_strtolower($filename);
        $score = match ($kind) {
            'excel' => 100,
            'unknown' => 40,
            'pdf' => 10,
            default => 0,
        };
        if (preg_match('/predmer|kolicin|količin|boq|specifikac/u', $n)) {
            $score += 25;
        }
        if (str_ends_with($n, '.xlsx') || str_ends_with($n, '.xlsm')) {
            $score += 10;
        }
        if (preg_match('/rekapitul|recap|saglasnost|analiza/u', $n)) {
            $score -= 15;
        }

        return $score;
    }

    public static function extensionFromName(string $pathOrName): string
    {
        $ext = strtolower(pathinfo($pathOrName, PATHINFO_EXTENSION));

        return preg_replace('/[^a-z0-9]/', '', $ext) ?? '';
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
            $guessExt = $this->guessExtension($filename);
            if ($guessExt === '') {
                $guessExt = self::filenameKind($filename) === 'excel' ? 'xlsx' : 'bin';
            }
            $path = $this->projectStorage->downloadGoogleFileIdToTemp($project, $googleId, $guessExt);

            return [$path, $this->sniffExtension($path, $guessExt), 'drive:'.$googleId];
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

        return [$tmp, $this->sniffExtension($tmp, $ext), 'local:'.$relative];
    }

    /**
     * @param  array{filename: string, google_file_id: ?string, local_filename: ?string, label: string}  $candidate
     * @return array{0: string, 1: string, 2: string}
     */
    private function downloadCandidate(Project $project, array $candidate): array
    {
        $file = new PlanUgovaranjaFile([
            'filename' => (string) (($candidate['local_filename'] ?? null) ?: ($candidate['filename'] ?? '')),
            'google_file_id' => $candidate['google_file_id'] ?? null,
        ]);
        [$path, $ext, $label] = $this->downloadToTemp($project, $file);

        return [$path, $ext, (string) ($candidate['label'] ?? $label)];
    }

    private function sniffExtension(string $path, string $hint = ''): string
    {
        $hint = strtolower($hint);
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string) fread($fh, 8) : '';
        if ($fh) {
            fclose($fh);
        }
        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($head, 'PK')) {
            return 'xlsx';
        }
        if (strlen($head) >= 2 && $head[0] === "\xD0" && $head[1] === "\xCF") {
            return 'xls';
        }
        if (in_array($hint, ['xlsx', 'xls', 'xlsm', 'csv', 'pdf'], true)) {
            return $hint === 'xlsm' ? 'xlsx' : $hint;
        }

        return $hint !== '' ? $hint : 'bin';
    }

    private function ensureTempExtension(string $path, string $ext): string
    {
        $ext = ltrim(strtolower($ext), '.');
        if ($ext === '' || ! is_file($path)) {
            return $path;
        }
        $current = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($current === $ext) {
            return $path;
        }
        $renamed = preg_replace('/\.[^.]+$/', '', $path).'.'.$ext;
        if (@rename($path, $renamed) && is_file($renamed)) {
            return $renamed;
        }

        return $path;
    }

    private function guessExtension(string $pathOrName): string
    {
        return self::extensionFromName($pathOrName);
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
     * @return array{sifra: ?string, pozicija_predmera: ?string, redni_broj: ?string, opis: ?string, jedinica: ?string, kolicina: float}|null
     */
    private function mapCellsToRow(array $cells): ?array
    {
        $rb = $this->strOrNull($cells['redni_broj'] ?? $cells['rb'] ?? $cells['r_br'] ?? $cells['r_b'] ?? null);
        $poz = $this->strOrNull($cells['poz'] ?? $cells['pozicija_predmera'] ?? $cells['pozicija'] ?? null);
        $sifra = $this->strOrNull($cells['sifra'] ?? $cells['šifra'] ?? $cells['sifra_pozicije'] ?? null);
        if ($sifra === null && PredmerSifra::isHierarchical($poz)) {
            $sifra = PredmerSifra::normalize($poz);
        }
        if ($sifra === null && PredmerSifra::isHierarchical($rb)) {
            $sifra = PredmerSifra::normalize($rb);
        }
        $pozicijaPredmera = $poz ?? $rb;
        $opis = $this->strOrNull($cells['opis'] ?? $cells['opis_aktivnosti'] ?? $cells['naziv'] ?? null);
        $jedinica = $this->strOrNull($cells['jm'] ?? $cells['jedinica'] ?? $cells['jedinica_mere'] ?? $cells['j_m'] ?? null);
        $kolicina = $this->parseQuantity($cells['kolicina'] ?? $cells['kol'] ?? null);

        if ($opis === null && $sifra === null && $pozicijaPredmera === null) {
            return null;
        }
        if ($kolicina === null || $kolicina <= 0) {
            return null;
        }
        if ($opis !== null && preg_match('/^(?:ukupno|rekapitulacija|suma|sveukupno)\b/iu', $opis)) {
            return null;
        }

        // Excel / AI — filter samo kontakt i cene; dimenzije su OK.
        if ($opis !== null && $this->lineIsNoise($opis.' '.($sifra ?? '').' '.($pozicijaPredmera ?? ''))) {
            return null;
        }
        if ($jedinica !== null) {
            $jmNorm = mb_strtolower(str_replace([' ', 'm²', 'm³'], ['', 'm2', 'm3'], $jedinica));
            if (! $this->isPlausibleOfferQtyRow($sifra ?? $pozicijaPredmera, $opis ?? '', $jmNorm, $kolicina)) {
                return null;
            }
        }

        return [
            'sifra' => $sifra !== null ? mb_substr($sifra, 0, 100) : null,
            'pozicija_predmera' => $pozicijaPredmera !== null ? mb_substr($pozicijaPredmera, 0, 100) : null,
            'redni_broj' => $rb !== null ? mb_substr($rb, 0, 100) : null,
            'opis' => $opis !== null ? mb_substr($opis, 0, 1000) : null,
            'jedinica' => $jedinica !== null ? mb_substr($jedinica, 0, 50) : null,
            'kolicina' => $kolicina,
        ];
    }

    /**
     * PDF putanja → BOQ redovi (Paddle OCR + heuristika + Ollama).
     * Koristi se kao pojačanje kad Document AI vrati premalo stavki.
     *
     * @return array{
     *   rows: list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>,
     *   method: string
     * }
     */
    public function extractPdfBoqFromPath(string $absolutePath): array
    {
        return $this->fromPdf($absolutePath);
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

        Log::info('Odobrena ponuda PDF tekst spreman', [
            'chars' => $chars,
            'quality' => round($this->scoreTextQuality($text), 1),
            'sample' => mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 160),
        ]);

        $heuristic = $this->parsePdfHeuristically($text);
        $heuristicUsable = $heuristic !== [] && ! $this->rowsLookGarbled($heuristic);

        if ($heuristicUsable && count($heuristic) >= 5) {
            return ['rows' => $this->finalizeQtyRows($heuristic), 'method' => 'pdf-heuristic'];
        }

        // OCR šum (ćirilica pročitana latin modelom) — lokalni oporavak pa Ollama
        $recoveredText = $this->recoverOcrSerbian($text);
        if ($recoveredText !== $text && $this->scoreTextQuality($recoveredText) > $this->scoreTextQuality($text) + 5) {
            $fromRecovered = $this->parsePdfHeuristically($recoveredText);
            if ($fromRecovered !== [] && ! $this->rowsLookGarbled($fromRecovered)) {
                return ['rows' => $this->finalizeQtyRows($fromRecovered), 'method' => 'pdf-ocr-recover'];
            }
            if (count($fromRecovered) > count($heuristic)) {
                $heuristic = $fromRecovered;
            }
        }

        $ollamaError = null;
        $ai = [];
        $repaired = [];
        try {
            $aiText = $this->scoreTextQuality($recoveredText) > $this->scoreTextQuality($text)
                ? $recoveredText
                : $text;
            $ai = $this->parsePdfWithOllama($aiText);

            // Ako heuristika ima VIŠE redova (čak i OCR šum) — ispravi opise, ne baci količine
            if (count($heuristic) > count($ai)) {
                $repaired = $this->repairRowOpisiWithOllama($heuristic);
            } elseif ($heuristic !== [] && $this->rowsLookGarbled($heuristic) && $ai === []) {
                $repaired = $this->repairRowOpisiWithOllama($heuristic);
            }
        } catch (\Throwable $e) {
            $ollamaError = $e->getMessage();
            Log::warning('Odobrena ponuda PDF Ollama parse failed', ['error' => $ollamaError]);
        }

        $best = $this->pickBestQtyRows([
            ['rows' => $ai, 'method' => 'pdf-ollama'],
            ['rows' => $repaired, 'method' => 'pdf-ollama-opis'],
            ['rows' => $heuristicUsable ? $heuristic : [], 'method' => 'pdf-heuristic'],
            ['rows' => $this->rowsLookGarbled($heuristic) ? [] : $heuristic, 'method' => 'pdf-heuristic'],
        ]);

        if ($best !== null) {
            return [
                'rows' => $this->finalizeQtyRows($best['rows']),
                'method' => $best['method'],
            ];
        }

        if ($heuristic !== []) {
            $cleaned = $this->cleanupGarbledRows($heuristic);
            if (! $this->rowsLookGarbled($cleaned)) {
                return ['rows' => $this->finalizeQtyRows($cleaned), 'method' => 'pdf-heuristic-cleanup'];
            }

            $hint = $ollamaError
                ? ' Ollama: '.$this->utf8($ollamaError)
                : ' Pokreni Ollama tunel ili uvezi Excel ponudu.';

            throw new \RuntimeException(
                'PDF je pročitan, ali opisi su OCR šum (npr. ćirilica pročitana kao latin). '
                .'Ne uvozim nečitljiv tekst.'.$hint
                .' Primer: '.mb_substr((string) ($cleaned[0]['opis'] ?? ''), 0, 80)
            );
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

    /**
     * Izaberi skup sa najviše čitljivih stavki (ne prvu Ollama stavku).
     *
     * @param  list<array{rows: list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>, method: string}>  $candidates
     * @return array{rows: list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>, method: string}|null
     */
    private function pickBestQtyRows(array $candidates): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($candidates as $cand) {
            $rows = $cand['rows'] ?? [];
            if ($rows === []) {
                continue;
            }
            $usable = ! $this->rowsLookGarbled($rows);
            if (! $usable) {
                continue;
            }
            $score = count($rows) * 10;
            // Bonus ako ima više različitih šifara / JM
            $sifre = [];
            foreach ($rows as $r) {
                $s = trim((string) ($r['sifra'] ?? ''));
                if ($s !== '') {
                    $sifre[$s] = true;
                }
            }
            $score += count($sifre) * 3;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $cand;
            }
        }

        return $best;
    }

    private function resolvePdfText(string $path): string
    {
        $native = '';
        try {
            $native = $this->normalizePdfCharset(trim($this->pdf->extractNativeOnly($path)));
        } catch (\Throwable $e) {
            Log::warning('Odobrena ponuda: native PDF extract failed', ['error' => $e->getMessage()]);
        }

        if (! $this->ocr->enabled()) {
            if ($native !== '') {
                return $native;
            }
            throw PaddleOcrException::disabled();
        }

        $ocrText = '';
        $ocrError = null;
        try {
            $ocr = $this->ocr->ocrFile($path, basename($path), [
                'max_pages' => min(80, max(60, (int) config('ai.paddleocr.max_pages', 40))),
                'from_end' => false,
                'dpi' => max(150, (int) config('ai.paddleocr.dpi', 150)),
            ]);
            $ocrText = $this->normalizePdfCharset(trim((string) ($ocr['text'] ?? '')));
            Log::info('Odobrena ponuda OCR latin', [
                'chars' => mb_strlen($ocrText),
                'pages_ocr' => $ocr['pages_ocr'] ?? null,
                'pages_total' => $ocr['pages_total'] ?? null,
            ]);

            // Latin model na ćirilici daje šum (IpnKJyIM…) — probaj cyrillic model
            $needCyr = $ocrText === ''
                || $this->scoreTextQuality($ocrText) < 30
                || $this->sampleLooksGarbled($ocrText)
                || ! $this->textLooksLikeQuantityTable($ocrText);
            if ($needCyr) {
                try {
                    $ocrCyr = $this->ocr->ocrFile($path, basename($path), [
                        'max_pages' => min(80, max(60, (int) config('ai.paddleocr.max_pages', 40))),
                        'from_end' => false,
                        'dpi' => max(150, (int) config('ai.paddleocr.dpi', 150)),
                        'lang' => 'cyrillic',
                    ]);
                    $cyrText = $this->normalizePdfCharset(trim((string) ($ocrCyr['text'] ?? '')));
                    if ($cyrText !== '') {
                        $cyrLat = $this->cyrillicToSerbianLatin($cyrText);
                        $preferCyr = $this->scoreTextQuality($cyrLat) > $this->scoreTextQuality($ocrText)
                            || ($this->textLooksLikeQuantityTable($cyrLat) && ! $this->textLooksLikeQuantityTable($ocrText));
                        if ($preferCyr) {
                            Log::info('Odobrena ponuda: biram OCR lang=cyrillic', [
                                'chars' => mb_strlen($cyrLat),
                                'pages_ocr' => $ocrCyr['pages_ocr'] ?? null,
                            ]);
                            $ocrText = $cyrLat;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::info('Odobrena ponuda: OCR cyrillic nije uspeo', ['error' => $e->getMessage()]);
                }
            }

            // Ako i dalje šum, probaj viši DPI (latin)
            if ($ocrText !== '' && $this->scoreTextQuality($ocrText) < 25) {
                try {
                    $ocrHi = $this->ocr->ocrFile($path, basename($path), [
                        'max_pages' => min(60, max(40, (int) config('ai.paddleocr.max_pages', 40))),
                        'from_end' => false,
                        'dpi' => 220,
                    ]);
                    $hiText = $this->normalizePdfCharset(trim((string) ($ocrHi['text'] ?? '')));
                    if ($hiText !== '' && $this->scoreTextQuality($hiText) > $this->scoreTextQuality($ocrText)) {
                        Log::info('Odobrena ponuda: OCR @220 DPI bolji od @150');
                        $ocrText = $hiText;
                    }
                } catch (\Throwable $e) {
                    Log::info('Odobrena ponuda: OCR retry @220 nije uspeo', ['error' => $e->getMessage()]);
                }
            }
        } catch (PaddleOcrException $e) {
            $ocrError = $e;
            Log::warning('Odobrena ponuda OCR fail', ['error' => $e->getMessage()]);
        }

        if ($ocrText === '' && $native === '') {
            throw $ocrError ?? PaddleOcrException::emptyResult();
        }
        if ($ocrText === '') {
            return $native;
        }
        if ($native === '') {
            return $ocrText;
        }

        $nativeScore = $this->scoreTextQuality($native);
        $ocrScore = $this->scoreTextQuality($ocrText);

        Log::info('Odobrena ponuda: native vs OCR kvalitet', [
            'native_chars' => mb_strlen($native),
            'native_score' => round($nativeScore, 1),
            'ocr_chars' => mb_strlen($ocrText),
            'ocr_score' => round($ocrScore, 1),
        ]);

        // Native tekstualni sloj često bolji od OCR šuma (O6jekat, 1peko…).
        if ($nativeScore > $ocrScore + 12) {
            return $native;
        }
        if ($ocrScore > $nativeScore + 8) {
            return $ocrText;
        }

        // Sličan kvalitet — spoji, OCR prvi pa native
        if (! str_contains($ocrText, mb_substr($native, 0, min(80, mb_strlen($native))))) {
            return trim($ocrText."\n\n".$native);
        }

        return $ocrText;
    }

    /**
     * Viši skor = čitljiviji srpski (latinica/ćirilica). OCR šum (O6jekat, HEO1IXOHOM) → nizak skor.
     */
    private function scoreTextQuality(string $text): float
    {
        $text = trim($text);
        if ($text === '') {
            return -1.0;
        }

        $sample = mb_substr($text, 0, 5000);
        $len = max(1, mb_strlen($sample));

        $digitInWord = preg_match_all(
            '/\b(?=[A-Za-zČĆŽŠĐčćžšđА-Яа-я]*\d)(?=[A-Za-zČĆŽŠĐčćžšđА-Яа-я0-9]*[A-Za-zČĆŽŠĐčćžšđА-Яа-я])[A-Za-zČĆŽŠĐčćžšđА-Яа-я0-9]{3,}\b/u',
            $sample
        ) ?: 0;
        $diacritic = preg_match_all('/[čćžšđČĆŽŠĐ]/u', $sample) ?: 0;
        $cyrillic = preg_match_all('/[А-Яа-яЂђЈјЉљЊњЋћЏџ]/u', $sample) ?: 0;
        $srWords = preg_match_all(
            '/\b(?:radovi|radova|beton|betonsk\w*|zemljan\w*|objekat|preko|armatur\w*|iskop\w*|nasip\w*|ugradnj\w*|montaž\w*|instalacij\w*|količin\w*|jedinic\w*|ponud\w*|pozicij\w*|materijal\w*|čelik\w*|oplat\w*|rovov\w*|drenaž\w*|asfalt\w*|malter\w*|fasad\w*|hidroizol\w*)\b/iu',
            $sample
        ) ?: 0;
        $upperNoise = preg_match_all('/\b[A-ZČĆŽŠĐ]{5,}\b/u', $sample) ?: 0;
        $mojibake = preg_match_all('/[ĐđŃńĹĺÂÃ]/u', $sample) ?: 0;

        $score = log($len + 1) * 8.0;
        $score += $diacritic * 2.5;
        $score += $cyrillic * 1.5;
        $score += $srWords * 18.0;
        $score -= $digitInWord * 10.0;
        $score -= max(0, $upperNoise - 8) * 2.0;
        $score -= $mojibake * 4.0;

        return $score;
    }

    /**
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     */
    private function rowsLookGarbled(array $rows): bool
    {
        if ($rows === []) {
            return true;
        }
        $bad = 0;
        foreach ($rows as $row) {
            if ($this->opisLooksGarbled($row['opis'] ?? null)) {
                $bad++;
            }
        }

        return $bad >= max(1, (int) ceil(count($rows) * 0.4));
    }

    private function opisLooksGarbled(?string $opis): bool
    {
        if ($opis === null || trim($opis) === '') {
            return true;
        }
        $o = trim($opis);
        // Tipičan OCR šum: cifra usred reči (O6jekat, 1peko, HEO1IXOHOM)
        if (preg_match('/[A-Za-zČĆŽŠĐčćžšđА-Яа-я]{1}\d[A-Za-zČĆŽŠĐčćžšđА-Яа-я0-9]*/u', $o)) {
            return true;
        }
        if (preg_match('/\d[A-Za-zČĆŽŠĐčćžšđА-Яа-я]{2,}/u', $o)) {
            return true;
        }
        // Niz velikih slova bez dijakritika / ćirilice (npr. IpnKJyIM)
        if (preg_match('/\b[A-Z]{4,}(?:\s+[A-Z0-9]{2,}){1,}\b/u', $o) && ! preg_match('/[čćžšđČĆŽŠĐА-Яа-я]/u', $o)) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function cleanupGarbledRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $opis = $this->recoverOcrSerbian((string) ($row['opis'] ?? ''));
            $row['opis'] = $opis !== '' ? $opis : ($row['opis'] ?? null);
            $out[] = $this->splitSifraFromOpis($row);
        }

        return $out;
    }

    /**
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function finalizeQtyRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $opis = trim((string) ($row['opis'] ?? ''));
            if ($opis !== '' && $this->opisLooksGarbled($opis)) {
                $opis = $this->recoverOcrSerbian($opis);
            }
            $row['opis'] = $opis !== '' ? $opis : null;
            $out[] = $this->splitSifraFromOpis($row);
        }

        return $this->uniqueRows($out);
    }

    /**
     * @param  array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}  $row
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}
     */
    private function splitSifraFromOpis(array $row): array
    {
        $opis = trim((string) ($row['opis'] ?? ''));
        $sifra = $this->strOrNull($row['sifra'] ?? null);
        if ($opis !== '' && preg_match('/^(\d+(?:\.\d+){1,4})\s+(.+)$/u', $opis, $m)) {
            if ($sifra === null) {
                $sifra = $m[1];
            }
            $opis = trim($m[2]);
        }
        $row['sifra'] = $sifra;
        $row['opis'] = $opis !== '' ? mb_substr($opis, 0, 1000) : null;

        return $row;
    }

    /**
     * Ollama: samo ispravi opise OCR šuma, zadrži JM/količinu.
     *
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function repairRowOpisiWithOllama(array $rows): array
    {
        $payload = [];
        foreach (array_slice($rows, 0, 80) as $i => $row) {
            $payload[] = [
                'i' => $i,
                'sifra' => $row['sifra'] ?? null,
                'opis_ocr' => $row['opis'] ?? '',
                'jedinica' => $row['jedinica'] ?? null,
                'kolicina' => $row['kolicina'] ?? null,
            ];
        }
        $jsonIn = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($jsonIn) || $jsonIn === '') {
            return [];
        }

        $prompt = <<<'PROMPT'
Ispravi OCR šum u "opis_ocr" u čitljiv SRPSKI LATINICA (građevinska ponuda).
Primeri: "O6jekat - 1peko" → "Objekat - preko"; "EKNI1a ca HEO1IXOHOM" → "Ekipa sa neophodnom…".
Zadrži smisao; ne izmišljaj nove stavke. Vrati ISKLJUČIVO JSON:
{"stavke":[{"i":0,"sifra":"5.1","opis":"…","jedinica":"m","kolicina":50}]}
PROMPT;

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => 'Ispravljaš OCR šum u srpski latinica. Samo JSON.'],
            ['role' => 'user', 'content' => $prompt."\n\nULAZ:\n".$jsonIn],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.05,
            'num_predict' => 3500,
            'max_context_chars' => 14000,
        ]);

        $json = json_decode($raw, true);
        if (! is_array($json) && preg_match('/\{.*\}/s', $raw, $m)) {
            $json = json_decode($m[0], true);
        }
        $list = is_array($json) ? ($json['stavke'] ?? null) : null;
        if (! is_array($list)) {
            return [];
        }

        $byIndex = [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                continue;
            }
            $idx = (int) ($item['i'] ?? -1);
            $opis = $this->strOrNull($item['opis'] ?? null);
            if ($idx < 0 || $opis === null) {
                continue;
            }
            $byIndex[$idx] = $opis;
        }

        $out = [];
        foreach ($rows as $i => $row) {
            if (isset($byIndex[$i])) {
                $row['opis'] = $byIndex[$i];
            }
            if (isset($list[$i]) && is_array($list[$i]) && ! empty($list[$i]['sifra']) && empty($row['sifra'])) {
                $row['sifra'] = $this->strOrNull($list[$i]['sifra']);
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Latin OCR na ćirilici: samo lagani fix; agresivni lookalike map kvari dobru latinicu.
     * Pravi oporavak: OCR lang=cyrillic + Ollama.
     */
    private function recoverOcrSerbian(string $s): string
    {
        return $this->fixOcrLatinNoise(trim($s));
    }

    private function looksLikeCyrillicOcrAsLatin(string $s): bool
    {
        if ($s === '') {
            return false;
        }
        $hY = preg_match_all('/[Hy]/u', $s) ?: 0;
        $upper = preg_match_all('/\b[A-Z]{3,}\b/u', $s) ?: 0;

        return $hY >= 2 || ($upper >= 2 && $this->opisLooksGarbled($s));
    }

    private function sampleLooksGarbled(string $text): bool
    {
        $sample = mb_substr(trim($text), 0, 800);
        if ($sample === '') {
            return true;
        }
        $lines = preg_split('/\n+/u', $sample) ?: [];
        $bad = 0;
        $checked = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if (mb_strlen($line) < 8) {
                continue;
            }
            $checked++;
            if ($this->opisLooksGarbled($line) || $this->looksLikeCyrillicOcrAsLatin($line)) {
                $bad++;
            }
            if ($checked >= 12) {
                break;
            }
        }

        return $checked > 0 && $bad >= max(1, (int) ceil($checked * 0.4));
    }

    /** Da li tekst liči na tabelu predmera (šifre + JM + brojevi), ne samo propratno pismo. */
    private function textLooksLikeQuantityTable(string $text): bool
    {
        $sample = mb_substr($text, 0, 8000);
        $jm = preg_match_all('/\b(?:m2|m3|m²|m³|kom\.?|kg|m|h|sat|pau[sš])\b/iu', $sample) ?: 0;
        $sifre = preg_match_all('/\b\d+\.\d{1,3}\b/u', $sample) ?: 0;
        $qtyTail = preg_match_all(
            '/\b(?:m2|m3|kom|kg|m|h)\s+((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)\b/iu',
            $sample
        ) ?: 0;

        return ($jm >= 3 && $sifre >= 2) || $qtyTail >= 2;
    }

    /** Lagane zamene očiglednog OCR šuma (latin model) + BoqOpisNormalizer. */
    private function fixOcrLatinNoise(string $s): string
    {
        $s = trim($s);
        if ($s === '') {
            return '';
        }

        $s = preg_replace_callback(
            '/\b([A-Za-zČĆŽŠĐčćžšđ]*?)0([A-Za-zČĆŽŠĐčćžšđ]+)\b/u',
            static fn ($m) => $m[1].'O'.$m[2],
            $s
        ) ?? $s;

        // Ako je čista ćirilica iz OCR lang=cyrillic — u latinicu za UI
        if (preg_match('/[А-Яа-яЂђЈјЉљЊњЋћЏџ]/u', $s) && ! preg_match('/[A-Za-z]{3,}/u', $s)) {
            $s = $this->cyrillicToSerbianLatin($s);
        }

        return $this->opisNorm()->clean($s) ?? '';
    }

    private function cyrillicToSerbianLatin(string $s): string
    {
        $digraphs = [
            'Љ' => 'Lj', 'љ' => 'lj', 'Њ' => 'Nj', 'њ' => 'nj',
            'Џ' => 'Dž', 'џ' => 'dž',
        ];
        $s = strtr($s, $digraphs);

        return strtr($s, [
            'А' => 'A', 'а' => 'a', 'Б' => 'B', 'б' => 'b', 'В' => 'V', 'в' => 'v',
            'Г' => 'G', 'г' => 'g', 'Д' => 'D', 'д' => 'd', 'Ђ' => 'Đ', 'ђ' => 'đ',
            'Е' => 'E', 'е' => 'e', 'Ж' => 'Ž', 'ж' => 'ž', 'З' => 'Z', 'з' => 'z',
            'И' => 'I', 'и' => 'i', 'Ј' => 'J', 'ј' => 'j', 'К' => 'K', 'к' => 'k',
            'Л' => 'L', 'л' => 'l', 'М' => 'M', 'м' => 'm', 'Н' => 'N', 'н' => 'n',
            'О' => 'O', 'о' => 'o', 'П' => 'P', 'п' => 'p', 'Р' => 'R', 'р' => 'r',
            'С' => 'S', 'с' => 's', 'Т' => 'T', 'т' => 't', 'Ћ' => 'Ć', 'ћ' => 'ć',
            'У' => 'U', 'у' => 'u', 'Ф' => 'F', 'ф' => 'f', 'Х' => 'H', 'х' => 'h',
            'Ц' => 'C', 'ц' => 'c', 'Ч' => 'Č', 'ч' => 'č', 'Ш' => 'Š', 'ш' => 'š',
        ]);
    }

    /** Probaj popravku enkodiranja — bez agresivnog CP1251 koji pravi ĐžŃ mojibake. */
    private function normalizePdfCharset(string $text): string
    {
        $text = $this->utf8($text);
        if ($text === '') {
            return '';
        }

        // UTF-8 pročitan kao Latin-1 → "ŃĐžŃ" umesto ćirilice
        if ($this->looksLikeUtf8Mojibake($text)) {
            $fixed = $this->fixUtf8Mojibake($text);
            if ($fixed !== $text && $this->scoreTextQuality($fixed) > $this->scoreTextQuality($text)) {
                $text = $fixed;
            }
        }

        if (! $this->looksLikeUtf8Mojibake($text) && $this->scoreTextQuality($text) >= 20) {
            return $text;
        }

        $best = $text;
        $bestScore = $this->scoreTextQuality($text);

        foreach (['Windows-1251', 'CP1251', 'ISO-8859-2'] as $enc) {
            try {
                $asUtf = @mb_convert_encoding($text, 'UTF-8', $enc);
            } catch (\ValueError $e) {
                continue;
            }
            if (! is_string($asUtf) || $asUtf === '' || $asUtf === $text) {
                continue;
            }
            if ($this->looksLikeUtf8Mojibake($asUtf)) {
                continue;
            }
            $sc = $this->scoreTextQuality($asUtf);
            if ($sc > $bestScore + 15) {
                $best = $asUtf;
                $bestScore = $sc;
            }
        }

        return $best;
    }

    private function looksLikeUtf8Mojibake(string $s): bool
    {
        $markers = preg_match_all('/[ĐđŃńĹĺÂÃÄÅÆČ]/u', $s) ?: 0;
        $cyrillic = preg_match_all('/[А-Яа-яЂђЈјЉљЊњЋћЏџ]/u', $s) ?: 0;

        // Tipičan mojibake: mnogo Đ/Ń, skoro bez prave ćirilice
        return $markers >= 5 && $cyrillic < 3;
    }

    private function fixUtf8Mojibake(string $s): string
    {
        $bytes = @iconv('UTF-8', 'ISO-8859-1//IGNORE', $s);
        if (! is_string($bytes) || $bytes === '') {
            return $s;
        }
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return $s;
        }

        return $bytes;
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
        // "m" dozvoljen (dužina/visina); € linije se već odbacuju u lineIsNoise.
        return '(?:m2|m3|m²|m³|m\s*2|m\s*3|kom\.?|komad|kg|t|set|kpl|pau[sš]|paus\.?|ls|h|sat|l|lit|m1|fm|jm|m(?![a-zA-Z0-9²3]))';
    }

    private function lineIsNoise(string $line): bool
    {
        // Samo kontakt / cene — dimenzije (m x m) su VALIDAN deo reda ponude.
        if (preg_match('/(?:telefon|tel\.?\s*:|fax|e-?mail|www\.|http|@|\+381)/iu', $line)) {
            return true;
        }
        if (preg_match('/(?:€|₤|¢|\bEUR\b|\bRSD\b|\bdin\.?\b)/iu', $line)) {
            return true;
        }
        if (preg_match('/^\s*[\d.,\s]+\s*(?:€|EUR|RSD|din\.?)?\s*$/iu', $line)) {
            return true;
        }
        if (preg_match('/^(?:rekapitulacija|pdv|stranica|page|bez\s+pdv|sa\s+pdv|napomena|cena\s*€|iznos\s*€)\b/iu', $line)) {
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
     * Dimenzija u tekstu: 125.55m X 52.7m / 37,1 m x 10,6 m
     */
    private function dimenzijaPattern(): string
    {
        return '(\d+(?:[.,]\d+)?\s*m\s*[x×X]\s*\d+(?:[.,]\d+)?\s*m)';
    }

    /**
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}|null
     */
    private function parsePdfQuantityLine(string $line): ?array
    {
        $jm = $this->jmPattern();
        $num = '((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)';
        $dim = $this->dimenzijaPattern();
        $sifra = '(\d+(?:\.\d+){1,4}|[A-Za-z]\d{0,3}(?:[.\-\/]\d+){0,3})';

        // 1) [šifra] opis dimenzije JM količina
        if (preg_match(
            '/^(?:'.$sifra.'\s+)?(.+?)\s+'.$dim.'\s+('.$jm.')\s+'.$num.'\s*$/iu',
            $line,
            $m
        )) {
            $opis = trim(($m[2] ?? '').' '.($m[3] ?? ''));
            $row = $this->buildQtyRow($m[1] ?? null, $opis, $m[4] ?? null, $m[5] ?? null);
            if ($row !== null) {
                $row['napomena'] = 'dim: '.$this->utf8($m[3] ?? '');
            }

            return $row;
        }

        // 2) [šifra] opis dimenzije količina JM
        if (preg_match(
            '/^(?:'.$sifra.'\s+)?(.+?)\s+'.$dim.'\s+'.$num.'\s+('.$jm.')\s*$/iu',
            $line,
            $m
        )) {
            $opis = trim(($m[2] ?? '').' '.($m[3] ?? ''));
            $row = $this->buildQtyRow($m[1] ?? null, $opis, $m[5] ?? null, $m[4] ?? null);
            if ($row !== null) {
                $row['napomena'] = 'dim: '.$this->utf8($m[3] ?? '');
            }

            return $row;
        }

        // 3) samo dimenzije JM količina (opis = dimenzija)
        if (preg_match(
            '/^'.$dim.'\s+('.$jm.')\s+'.$num.'\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow(null, $m[1] ?? '', $m[2] ?? null, $m[3] ?? null);
        }

        // 4) [šifra] opis JM količina
        if (preg_match(
            '/^(?:'.$sifra.'\s+)?(.+?)\s+('.$jm.')\s+'.$num.'\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow($m[1] ?? null, $m[2] ?? '', $m[3] ?? null, $m[4] ?? null);
        }

        // 5) [šifra] opis količina JM
        if (preg_match(
            '/^(?:'.$sifra.'\s+)?(.+?)\s+'.$num.'\s+('.$jm.')\s*$/iu',
            $line,
            $m
        )) {
            return $this->buildQtyRow($m[1] ?? null, $m[2] ?? '', $m[4] ?? null, $m[3] ?? null);
        }

        return null;
    }

    /**
     * @return array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float, napomena?: ?string}|null
     */
    private function buildQtyRow(mixed $sifra, string $opis, mixed $jm, mixed $qtyRaw): ?array
    {
        $opis = trim(preg_replace('/\s+/u', ' ', $opis) ?? '');
        $opis = trim($opis, " \t-–—:|");
        $opis = $this->utf8($opis);
        $opis = $this->fixOcrLatinNoise($opis);
        if ($opis === '' || mb_strlen($opis) < 2) {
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

        if (! $this->isPlausibleOfferQtyRow($sifra, $opis, $jedinica, $kolicina)) {
            return null;
        }

        // Ako je "šifra" zapravo deo dimenzije (125.55), spoji u opis
        $sifraStr = $this->strOrNull($sifra);
        if ($sifraStr !== null && preg_match('/^\d+(?:[.,]\d+)?$/u', $sifraStr) && ! preg_match('/\d+\.\d+\.\d+/', $sifraStr)) {
            $opis = trim($sifraStr.' '.$opis);
            $sifraStr = null;
        }

        return [
            'sifra' => $sifraStr !== null ? mb_substr($sifraStr, 0, 100) : null,
            'opis' => mb_substr($opis, 0, 1000),
            'jedinica' => mb_substr($jedinica, 0, 50),
            'kolicina' => $kolicina,
        ];
    }

    private function isPlausibleOfferQtyRow(mixed $sifra, string $opis, string $jedinica, float $kolicina): bool
    {
        $combined = mb_strtolower($opis.' '.((string) $sifra));

        if (preg_match('/(?:telefon|tel\.?\s*:|€|eur|rsd|\+381|www\.|@)/iu', $combined)) {
            return false;
        }
        if (preg_match('/^\s*[\d.,]+\s*(?:€|eur)?\s*$/iu', $opis)) {
            return false;
        }
        // JM mora biti stvarna jedinica mere
        if (! preg_match('/^(?:m2|m3|kom|komad|kg|t|set|kpl|paus|pauš|ls|h|sat|l|lit|m1|fm|jm|m)$/iu', $jedinica)) {
            return false;
        }
        // Opis: latinica, ćirilica ili dimenzija (broj m x broj m)
        $hasLetters = (bool) preg_match('/[a-zA-ZčćžšđČĆŽŠĐа-яА-ЯёЂђЈјЉљЊњЋћЏџ]{2,}/u', $opis);
        $hasDim = (bool) preg_match('/\d+(?:[.,]\d+)?\s*m\s*[x×X]\s*\d+/u', $opis);
        if (! $hasLetters && ! $hasDim) {
            return false;
        }

        return true;
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function parsePdfWithOllama(string $text): array
    {
        $chunks = $this->pickQuantityChunks($text, 12000, mb_strlen($text) > 14000 ? 2 : 1);
        $merged = [];
        foreach ($chunks as $chunk) {
            $part = $this->parsePdfWithOllamaChunk($chunk);
            foreach ($part as $row) {
                $merged[] = $row;
            }
        }

        return $this->uniqueRows($merged);
    }

    /**
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float}>
     */
    private function parsePdfWithOllamaChunk(string $chunk): array
    {
        $prompt = <<<'PROMPT'
Iz teksta ODOBRENE PONUDE izvuci SVE stavke sa količinom — ne samo jednu.
Format: šifra (npr. 5.1) · opis · JM (m/m2/m3/kom/h…) · količina.
Tekst može biti OCR šum — ISPRAVI opis u čitljiv SRPSKI LATINICA.
Vrati ISKLJUČIVO JSON sa SVIM stavkama:
{"stavke":[
  {"sifra":"5.1","opis":"…","jedinica":"m","kolicina":50},
  {"sifra":"5.2","opis":"…","jedinica":"m","kolicina":50}
]}
Pravila:
- izvuci SVAKU liniju koja ima JM + količinu
- dimenzije (m x m) idu u opis
- kolicina: broj ("1.000" ili "1.000,00" → 1000; "50,000" → 50)
- NE izostavljaj stavke; NE mešaj €/EUR cene sa količinama
- isključi: telefon, PDV, rekapitulaciju cena
Ako nema stavki: {"stavke":[]}
PROMPT;

        $raw = $this->ollama->chat([
            ['role' => 'system', 'content' => 'Parser građevinskih ponuda. Izvuci SVE stavke u JSON. Opise na srpskoj latinici.'],
            ['role' => 'user', 'content' => $prompt."\n\nTEKST:\n".$chunk],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.05,
            'num_predict' => 6000,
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
                'sifra' => $row['sifra'] ?? null,
                'poz' => $row['poz'] ?? $row['pozicija_predmera'] ?? null,
                'redni_broj' => $row['redni_broj'] ?? $row['rb'] ?? null,
                'opis' => $row['opis'] ?? $row['naziv'] ?? null,
                'jm' => $row['jedinica'] ?? $row['jm'] ?? null,
                'kolicina' => $row['kolicina'] ?? $row['qty'] ?? null,
            ]);
            if ($mapped !== null) {
                $out[] = $mapped;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function pickQuantityChunks(string $text, int $maxChars, int $maxChunks): array
    {
        $len = mb_strlen($text);
        if ($len <= $maxChars) {
            return [$text];
        }

        $window = $maxChars;
        $step = (int) max(800, floor($window / 3));
        $scored = [];
        for ($start = 0; $start + (int) ($window * 0.4) < $len; $start += $step) {
            $slice = mb_substr($text, $start, $window);
            $nums = preg_match_all('/\d+([.,]\d+)?/u', $slice) ?: 0;
            $jm = preg_match_all('/\b(?:m2|m3|m²|m³|kom|kg|m|h|sat)\b/iu', $slice) ?: 0;
            $sifre = preg_match_all('/\b\d+\.\d+\b/u', $slice) ?: 0;
            $scored[] = [
                'start' => $start,
                'score' => $nums + $jm * 5 + $sifre * 8,
                'text' => $slice,
            ];
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        $out = [];
        $usedStarts = [];
        foreach ($scored as $row) {
            $tooClose = false;
            foreach ($usedStarts as $u) {
                if (abs($row['start'] - $u) < (int) ($window * 0.45)) {
                    $tooClose = true;
                    break;
                }
            }
            if ($tooClose) {
                continue;
            }
            $out[] = $row['text'];
            $usedStarts[] = $row['start'];
            if (count($out) >= $maxChunks) {
                break;
            }
        }

        return $out !== [] ? $out : [mb_substr($text, 0, $maxChars)];
    }

    private function pickDenseQuantityChunk(string $text, int $maxChars): string
    {
        $chunks = $this->pickQuantityChunks($text, $maxChars, 1);

        return $chunks[0] ?? mb_substr($text, 0, $maxChars);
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
     * @param  list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float, napomena?: ?string}>  $rows
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float, napomena?: ?string}>
     */
    private function sanitizeRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $opis = $this->strOrNull($row['opis'] ?? null);
            if ($opis !== null) {
                $opis = $this->opisNorm()->clean($opis);
            }
            $item = [
                'sifra' => $this->strOrNull($row['sifra'] ?? null),
                'pozicija_predmera' => $this->strOrNull($row['pozicija_predmera'] ?? null),
                'redni_broj' => $this->strOrNull($row['redni_broj'] ?? null),
                'opis' => $opis,
                'jedinica' => $this->strOrNull($row['jedinica'] ?? null),
                'kolicina' => (float) ($row['kolicina'] ?? 0),
            ];
            $nap = $this->strOrNull($row['napomena'] ?? null);
            if ($nap !== null) {
                $item['napomena'] = $nap;
            }
            $out[] = $item;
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

        $converted = @mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252, ISO-8859-2, Windows-1251');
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
            $key = mb_strtolower(trim(($row['sifra'] ?? '').'|'.($row['pozicija_predmera'] ?? '').'|'.($row['opis'] ?? '').'|'.($row['jedinica'] ?? '')));
            if (trim($key, '|') === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }

        return $out;
    }
}
