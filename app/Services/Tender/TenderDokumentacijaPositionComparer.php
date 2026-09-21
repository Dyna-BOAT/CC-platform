<?php

namespace App\Services\Tender;

use App\Services\OfferComparison\OfferPdfItemsParser;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Str;

/**
 * Poređenje stavki između dva izvora analize: po opisu, zatim cena / isporuka.
 */
class TenderDokumentacijaPositionComparer
{
    public const MATCH_THRESHOLD = 0.78;

    private const PRICE_TOL_ABS = 0.01;

    private const PRICE_TOL_REL = 0.005;

    private const QTY_TOL = 0.0001;

    public function __construct(
        private readonly PredmerExcelReader $reader,
        private readonly PredmerRowNormalizer $normalizer,
        private readonly OfferPdfItemsParser $pdfParser,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  array<string, string>  $localByPath  drive path => local temp file
     * @return array<string, mixed>
     */
    public function compare(array $sources, array $localByPath): array
    {
        $parsed = [];
        foreach ($sources as $source) {
            $path = (string) ($source['path'] ?? '');
            $local = $localByPath[$path] ?? null;
            if (! is_string($local) || ! is_file($local)) {
                continue;
            }
            $name = (string) ($source['name'] ?? basename($path));
            $ext = strtolower((string) ($source['extension'] ?? pathinfo($path, PATHINFO_EXTENSION)));
            $sheets = isset($source['sheets']) && is_array($source['sheets']) ? $source['sheets'] : null;
            try {
                $items = $this->parseItems($local, $ext, $sheets);
            } catch (\Throwable) {
                $items = [];
            }
            $parsed[] = [
                'path' => $path,
                'name' => $name,
                'extension' => $ext,
                'role' => $this->guessRole($name, $ext),
                'item_count' => count($items),
                'items' => $items,
            ];
        }

        $withItems = array_values(array_filter($parsed, fn ($s) => ($s['item_count'] ?? 0) > 0));
        if ($withItems === []) {
            return [
                'ok' => false,
                'message' => 'Nisu prepoznate stavke (šifra/opis/količina) ni u jednom izabranom dokumentu. Za poređenje pozicija treba Excel predmer ili PDF sa tabelom stavki.',
                'side_a' => null,
                'side_b' => null,
                'counts' => $this->emptyCounts(),
                'rows' => [],
            ];
        }

        $sideA = $this->pickSideA($withItems);
        $sideB = $this->pickSideB($withItems, $sideA);
        if ($sideB === null) {
            return [
                'ok' => false,
                'message' => 'Za poređenje treba drugi dokument sa stavkama (predmer vs ponuda / drugi predmer). Pročitano: '
                    .$sideA['name'].' ('.$sideA['item_count'].' stavki).',
                'side_a' => $this->sideMeta($sideA),
                'side_b' => null,
                'counts' => $this->emptyCounts($sideA['item_count']),
                'rows' => [],
            ];
        }

        $rows = $this->matchRows($sideA['items'], $sideB['items']);
        $counts = $this->countRows($rows);

        return [
            'ok' => true,
            'message' => $this->summaryMessage($counts, $sideA['name'], $sideB['name']),
            'side_a' => $this->sideMeta($sideA),
            'side_b' => $this->sideMeta($sideB),
            'counts' => $counts,
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $aItems
     * @param  list<array<string, mixed>>  $bItems
     * @return list<array<string, mixed>>
     */
    public function matchRows(array $aItems, array $bItems): array
    {
        $usedA = [];
        $rows = [];

        foreach ($bItems as $bIndex => $b) {
            $bestI = null;
            $bestScore = 0.0;
            foreach ($aItems as $aIndex => $a) {
                if (isset($usedA[$aIndex])) {
                    continue;
                }
                $score = $this->scorePair($a, $b);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestI = $aIndex;
                }
            }

            if ($bestI !== null && $bestScore >= self::MATCH_THRESHOLD) {
                $usedA[$bestI] = true;
                $rows[] = $this->matchedRow($aItems[$bestI], $b, $bestScore);
            } else {
                $rows[] = $this->uniqueRow('unique_b', $b, 'Nova pozicija');
            }
        }

        foreach ($aItems as $aIndex => $a) {
            if (isset($usedA[$aIndex])) {
                continue;
            }
            $rows[] = $this->uniqueRow('unique_a', $a, 'Samo u predmeru');
        }

        usort($rows, function ($x, $y) {
            $order = [
                'unique_b' => 0,
                'unique_a' => 1,
                'opis_changed' => 2,
                'cena_diff' => 3,
                'isporuka_diff' => 4,
                'qty_diff' => 5,
                'ok' => 6,
            ];
            $sx = $order[$x['kind'] ?? 'ok'] ?? 9;
            $sy = $order[$y['kind'] ?? 'ok'] ?? 9;
            if ($sx !== $sy) {
                return $sx <=> $sy;
            }

            return strcmp((string) ($x['sifra'] ?? $x['poz'] ?? ''), (string) ($y['sifra'] ?? $y['poz'] ?? ''));
        });

        return $rows;
    }

    /**
     * Inline word diff: removed from A (del), added/changed in B (red).
     */
    public function opisDiffHtml(?string $from, ?string $to): string
    {
        $from = trim((string) $from);
        $to = trim((string) $to);
        if ($from === $to) {
            return e($to !== '' ? $to : $from);
        }
        if ($from === '' || $to === '') {
            return '<span class="text-danger">'.e($to !== '' ? $to : $from).'</span>';
        }

        $a = preg_split('/(\s+)/u', $from, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $b = preg_split('/(\s+)/u', $to, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $aWords = [];
        $bWords = [];
        foreach ($a as $i => $tok) {
            if ($i % 2 === 0 && $tok !== '') {
                $aWords[] = ['i' => $i, 't' => $tok];
            }
        }
        foreach ($b as $i => $tok) {
            if ($i % 2 === 0 && $tok !== '') {
                $bWords[] = ['i' => $i, 't' => $tok];
            }
        }

        $lcs = $this->wordLcs(
            array_map(fn ($w) => PredmerPositionKey::normalizeOpis($w['t']) ?? '', $aWords),
            array_map(fn ($w) => PredmerPositionKey::normalizeOpis($w['t']) ?? '', $bWords),
        );
        $keepA = [];
        $keepB = [];
        foreach ($lcs as [$ia, $ib]) {
            $keepA[$ia] = true;
            $keepB[$ib] = true;
        }

        $html = '';
        foreach ($aWords as $ai => $w) {
            if (! isset($keepA[$ai])) {
                $html .= '<del class="text-danger text-decoration-line-through">'.e($w['t']).'</del> ';
            }
        }
        foreach ($b as $i => $tok) {
            if ($i % 2 === 1) {
                $html .= $tok;

                continue;
            }
            if ($tok === '') {
                continue;
            }
            $wi = null;
            foreach ($bWords as $idx => $w) {
                if ($w['i'] === $i) {
                    $wi = $idx;
                    break;
                }
            }
            if ($wi !== null && ! isset($keepB[$wi])) {
                $html .= '<span class="text-danger fw-semibold">'.e($tok).'</span>';
            } else {
                $html .= e($tok);
            }
        }

        return trim($html);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public function scorePair(array $a, array $b): float
    {
        $opis = PredmerPositionKey::opisSimilarity($a['opis'] ?? null, $b['opis'] ?? null);
        if ($opis >= 0.5) {
            return $opis;
        }
        $sa = PredmerPositionKey::sifraKey($a['sifra'] ?? null);
        $sb = PredmerPositionKey::sifraKey($b['sifra'] ?? null);
        if ($sa && $sb && $sa === $sb) {
            return max($opis, 0.72);
        }

        return $opis;
    }

    /**
     * @param  list<string>|null  $onlySheets
     * @return list<array<string, mixed>>
     */
    public function parseItems(string $localPath, string $extension, ?array $onlySheets): array
    {
        if ($extension === 'pdf') {
            return $this->normalizeParsed($this->pdfParser->parse($localPath));
        }
        if (! in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            return [];
        }

        $rawRows = $this->reader->readFile($localPath, $onlySheets);
        $out = [];
        $seen = [];
        foreach ($rawRows as $raw) {
            $cells = is_array($raw['cells'] ?? null) ? $raw['cells'] : [];
            $norm = $this->normalizer->normalize($cells, [
                'source_sheet' => $raw['sheet'] ?? null,
                'row_number' => $raw['row_number'] ?? null,
            ]);
            if ($norm === null) {
                continue;
            }
            if (($norm['row_type'] ?? null) === 'grupa' && ($norm['kolicina'] ?? null) === null) {
                continue;
            }
            $opis = $norm['opis_aktivnosti'] ?? null;
            $sifra = $norm['sifra'] ?? null;
            $rb = $norm['redni_broj_pozicije'] ?? null;
            $poz = $norm['pozicija_predmera'] ?? null;
            $key = PredmerPositionKey::opisKey($opis)
                ?? PredmerPositionKey::sifraKey($sifra)
                ?? (PredmerSifra::isHierarchical($poz) ? PredmerPositionKey::sifraKey($poz) : PredmerPositionKey::rbKey($poz))
                ?? PredmerPositionKey::rbKey($rb);
            if ($key === null) {
                continue;
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $kolicina = isset($norm['kolicina']) ? (float) $norm['kolicina'] : null;
            $cena = isset($norm['cena']) ? (float) $norm['cena'] : null;
            $ukupno = isset($norm['vrednost_izlazna_ponuda']) ? (float) $norm['vrednost_izlazna_ponuda'] : null;
            if ($ukupno === null && $kolicina !== null && $cena !== null) {
                $ukupno = round($kolicina * $cena, 4);
            }
            $out[] = [
                'match_key' => $key,
                'sifra' => $sifra,
                'poz' => $poz !== null ? (string) $poz : ($rb !== null ? (string) $rb : null),
                'opis' => $opis,
                'jm' => $norm['jedinica_mere'] ?? null,
                'kolicina' => $kolicina,
                'cena' => $cena,
                'ukupno' => $ukupno,
                'isporuka' => $this->pickIsporuka($cells, (string) $opis),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizeParsed(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $opis = $item['opis'] ?? null;
            $out[] = [
                'match_key' => $item['match_key'] ?? PredmerPositionKey::opisKey($opis),
                'sifra' => $item['sifra'] ?? null,
                'poz' => $item['redni_broj'] ?? null,
                'opis' => $opis,
                'jm' => $item['jm'] ?? null,
                'kolicina' => $item['kolicina'] ?? null,
                'cena' => $item['cena'] ?? null,
                'ukupno' => $item['ukupno'] ?? null,
                'isporuka' => $this->pickIsporuka([], (string) $opis),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function matchedRow(array $a, array $b, float $score): array
    {
        $opisSame = PredmerPositionKey::normalizeOpis($a['opis'] ?? null)
            === PredmerPositionKey::normalizeOpis($b['opis'] ?? null);
        $cenaDiff = $this->numberDiffers($a['cena'] ?? null, $b['cena'] ?? null, self::PRICE_TOL_ABS, self::PRICE_TOL_REL)
            || $this->numberDiffers($a['ukupno'] ?? null, $b['ukupno'] ?? null, self::PRICE_TOL_ABS, self::PRICE_TOL_REL);
        $qtyDiff = $this->numberDiffers($a['kolicina'] ?? null, $b['kolicina'] ?? null, self::QTY_TOL, self::QTY_TOL);
        $ispA = $this->normIsporuka($a['isporuka'] ?? null);
        $ispB = $this->normIsporuka($b['isporuka'] ?? null);
        $isporukaDiff = $ispA !== $ispB && ($ispA !== '' || $ispB !== '');

        $kind = 'ok';
        if (! $opisSame) {
            $kind = 'opis_changed';
        } elseif ($cenaDiff) {
            $kind = 'cena_diff';
        } elseif ($isporukaDiff) {
            $kind = 'isporuka_diff';
        } elseif ($qtyDiff) {
            $kind = 'qty_diff';
        }

        return [
            'kind' => $kind,
            'label' => match ($kind) {
                'opis_changed' => 'Izmenjen opis',
                'cena_diff' => 'Razlika u ceni',
                'isporuka_diff' => 'Razlika u isporuci',
                'qty_diff' => 'Razlika u količini',
                default => 'Poklapa se',
            },
            'score' => round($score, 3),
            'sifra' => $b['sifra'] ?? $a['sifra'] ?? null,
            'poz' => $b['poz'] ?? $a['poz'] ?? null,
            'jm' => $b['jm'] ?? $a['jm'] ?? null,
            'opis_a' => $a['opis'] ?? null,
            'opis_b' => $b['opis'] ?? null,
            'opis_diff_html' => $opisSame
                ? e((string) ($b['opis'] ?? $a['opis'] ?? ''))
                : $this->opisDiffHtml((string) ($a['opis'] ?? ''), (string) ($b['opis'] ?? '')),
            'opis_changed' => ! $opisSame,
            'kolicina_a' => $a['kolicina'] ?? null,
            'kolicina_b' => $b['kolicina'] ?? null,
            'qty_diff' => $qtyDiff,
            'cena_a' => $a['cena'] ?? null,
            'cena_b' => $b['cena'] ?? null,
            'ukupno_a' => $a['ukupno'] ?? null,
            'ukupno_b' => $b['ukupno'] ?? null,
            'cena_diff' => $cenaDiff,
            'isporuka_a' => $a['isporuka'] ?? null,
            'isporuka_b' => $b['isporuka'] ?? null,
            'isporuka_diff' => $isporukaDiff,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function uniqueRow(string $kind, array $item, string $label): array
    {
        $opis = (string) ($item['opis'] ?? '');

        return [
            'kind' => $kind,
            'label' => $label,
            'score' => null,
            'sifra' => $item['sifra'] ?? null,
            'poz' => $item['poz'] ?? null,
            'jm' => $item['jm'] ?? null,
            'opis_a' => $kind === 'unique_a' ? $opis : null,
            'opis_b' => $kind === 'unique_b' ? $opis : null,
            'opis_diff_html' => e($opis),
            'opis_changed' => false,
            'kolicina_a' => $kind === 'unique_a' ? ($item['kolicina'] ?? null) : null,
            'kolicina_b' => $kind === 'unique_b' ? ($item['kolicina'] ?? null) : null,
            'qty_diff' => false,
            'cena_a' => $kind === 'unique_a' ? ($item['cena'] ?? null) : null,
            'cena_b' => $kind === 'unique_b' ? ($item['cena'] ?? null) : null,
            'ukupno_a' => $kind === 'unique_a' ? ($item['ukupno'] ?? null) : null,
            'ukupno_b' => $kind === 'unique_b' ? ($item['ukupno'] ?? null) : null,
            'cena_diff' => false,
            'isporuka_a' => $kind === 'unique_a' ? ($item['isporuka'] ?? null) : null,
            'isporuka_b' => $kind === 'unique_b' ? ($item['isporuka'] ?? null) : null,
            'isporuka_diff' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $cells
     */
    public function pickIsporuka(array $cells, string $opis): ?string
    {
        foreach ($cells as $k => $v) {
            $slug = Str::slug((string) $k, '_');
            if (! preg_match('/napomen|isporuk|paritet|rok|franco|gradilist|nacin/u', $slug)) {
                continue;
            }
            $t = trim((string) $v);
            if ($t !== '' && ! is_numeric(str_replace([',', '.'], '', $t))) {
                return Str::limit($t, 180, '…');
            }
        }
        if (preg_match('/(.{0,50}(?:isporuk|paritet|franco|dap\b|exw\b|fco\b|rok ispor).{0,50})/ui', $opis, $m)) {
            return trim(preg_replace('/\s+/u', ' ', $m[1]) ?? $m[1]);
        }

        return null;
    }

    private function normIsporuka(?string $v): string
    {
        $n = PredmerPositionKey::normalizeOpis($v);

        return $n ?? '';
    }

    private function numberDiffers(?float $a, ?float $b, float $absTol, float $relTol): bool
    {
        if ($a === null && $b === null) {
            return false;
        }
        if ($a === null || $b === null) {
            return true;
        }
        $d = abs($a - $b);
        if ($d <= $absTol) {
            return false;
        }
        $base = max(abs($a), abs($b), 1e-9);

        return ($d / $base) > $relTol;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: int, 1: int}>
     */
    private function wordLcs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        if ($n === 0 || $m === 0) {
            return [];
        }
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $dp[$i][$j] = ($a[$i] !== '' && $a[$i] === $b[$j])
                    ? $dp[$i + 1][$j + 1] + 1
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }
        $pairs = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] !== '' && $a[$i] === $b[$j]) {
                $pairs[] = [$i, $j];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $pairs;
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return array<string, mixed>
     */
    private function pickSideA(array $sources): array
    {
        foreach ($sources as $s) {
            if (($s['role'] ?? '') === 'predmer') {
                return $s;
            }
        }

        return $sources[0];
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  array<string, mixed>  $sideA
     * @return array<string, mixed>|null
     */
    private function pickSideB(array $sources, array $sideA): ?array
    {
        foreach ($sources as $s) {
            if (($s['path'] ?? '') === ($sideA['path'] ?? '')) {
                continue;
            }

            return $s;
        }

        return null;
    }

    private function guessRole(string $name, string $ext): string
    {
        $n = mb_strtolower($name);
        if (str_contains($n, 'predmer') || str_contains($n, 'predračun') || str_contains($n, 'predracun')) {
            return 'predmer';
        }
        if (str_contains($n, 'ponud')) {
            return 'ponuda';
        }
        if (in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return 'tabela';
        }

        return 'dokument';
    }

    /**
     * @param  array<string, mixed>  $side
     * @return array{name: string, path: string, role: string, item_count: int}
     */
    private function sideMeta(array $side): array
    {
        return [
            'name' => (string) ($side['name'] ?? ''),
            'path' => (string) ($side['path'] ?? ''),
            'role' => (string) ($side['role'] ?? ''),
            'item_count' => (int) ($side['item_count'] ?? 0),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function emptyCounts(int $a = 0): array
    {
        return [
            'total' => $a,
            'ok' => 0,
            'unique_a' => $a,
            'unique_b' => 0,
            'opis_changed' => 0,
            'cena_diff' => 0,
            'isporuka_diff' => 0,
            'qty_diff' => 0,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function countRows(array $rows): array
    {
        $c = $this->emptyCounts(0);
        $c['total'] = count($rows);
        foreach ($rows as $row) {
            $kind = (string) ($row['kind'] ?? 'ok');
            if ($kind === 'ok') {
                $c['ok']++;
            } elseif ($kind === 'unique_a') {
                $c['unique_a']++;
            } elseif ($kind === 'unique_b') {
                $c['unique_b']++;
            }
            if (! empty($row['opis_changed'])) {
                $c['opis_changed']++;
            }
            if (! empty($row['cena_diff'])) {
                $c['cena_diff']++;
            }
            if (! empty($row['isporuka_diff'])) {
                $c['isporuka_diff']++;
            }
            if (! empty($row['qty_diff'])) {
                $c['qty_diff']++;
            }
        }

        return $c;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function summaryMessage(array $counts, string $aName, string $bName): string
    {
        return sprintf(
            'Poređeno „%s” ↔ „%s”: %d stavki · %d novih · %d samo u predmeru · %d izmenjen opis · %d Δ cena · %d Δ isporuka · %d poklapa se.',
            $aName,
            $bName,
            (int) $counts['total'],
            (int) $counts['unique_b'],
            (int) $counts['unique_a'],
            (int) $counts['opis_changed'],
            (int) $counts['cena_diff'],
            (int) $counts['isporuka_diff'],
            (int) $counts['ok']
        );
    }
}
