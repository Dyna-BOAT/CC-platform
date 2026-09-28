<?php

namespace App\Services\DocumentAi;

use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;

/**
 * NormalizedDocument → BOQ stavke (tabele / markdown / regex linije).
 */
class BoqExtractor
{
    private const JM = 'm2|m²|m3|m³|m1|m¹|kom|kg|t|h|ls|pauš|paus|set|kom\.|km|a|ha';

    public function __construct(
        private readonly ?BoqOpisNormalizer $opisNormalizer = null,
    ) {}

    private function opis(): BoqOpisNormalizer
    {
        return $this->opisNormalizer ?? new BoqOpisNormalizer;
    }

    /**
     * @return list<array{
     *   sifra: ?string,
     *   redni_broj: ?string,
     *   opis: ?string,
     *   jm: ?string,
     *   jedinica: ?string,
     *   kolicina: ?float,
     *   cena: ?float,
     *   ukupno: ?float,
     *   match_key: string,
     *   provider: string,
     *   extract_path: string,
     *   page: ?int
     * }>
     */
    public function extract(NormalizedDocument $doc): array
    {
        $items = [];
        $seen = [];

        foreach ($doc->tables as $table) {
            foreach ($this->fromTable($table, $doc->source) as $item) {
                $key = $item['match_key'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $items[] = $item;
            }
        }

        if ($items === [] && $doc->markdown !== '') {
            foreach (MarkdownTableParser::parse($doc->markdown) as $table) {
                foreach ($this->fromTable($table, $doc->source) as $item) {
                    $key = $item['match_key'];
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $items[] = $item;
                }
            }
        }

        if ($items === []) {
            $text = $doc->text !== '' ? $doc->text : $doc->markdown;
            foreach ($this->fromPlainText($text, $doc->source) as $item) {
                $key = $item['match_key'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $items[] = $item;
            }
        }

        $items = $this->opis()->cleanItems($items);

        usort($items, function ($a, $b) {
            return PredmerSifra::compare($a['sifra'] ?? $a['redni_broj'], $b['sifra'] ?? $b['redni_broj']);
        });

        return $items;
    }

    /**
     * @param  array{cells: list<list<string>>, page?: int|null}  $table
     * @return list<array<string, mixed>>
     */
    private function fromTable(array $table, string $provider): array
    {
        $cells = $table['cells'] ?? [];
        if (count($cells) < 2) {
            return [];
        }

        $header = array_map(fn ($c) => mb_strtolower(trim((string) $c)), $cells[0]);
        $map = $this->mapHeader($header);
        $out = [];
        $page = isset($table['page']) ? (int) $table['page'] : null;

        for ($i = 1, $n = count($cells); $i < $n; $i++) {
            $row = $cells[$i];
            $get = function (string $field) use ($map, $row): ?string {
                $idx = $map[$field] ?? null;
                if ($idx === null || ! isset($row[$idx])) {
                    return null;
                }
                $v = trim((string) $row[$idx]);

                return $v !== '' ? $v : null;
            };

            $opis = $get('opis');
            $sifra = PredmerSifra::normalize($get('sifra'));
            $rb = $get('rb');
            $jm = $get('jm');
            $kolicina = $this->toFloat($get('kolicina'));
            $cena = $this->toFloat($get('cena'));
            $ukupno = $this->toFloat($get('ukupno'));

            if ($opis === null && $sifra === null && $rb === null) {
                // Positional fallback: col0=rb/sifra, col1=opis, …
                if (count($row) >= 3) {
                    $rb = $rb ?? trim((string) ($row[0] ?? '')) ?: null;
                    $opis = trim((string) ($row[1] ?? '')) ?: null;
                    if ($jm === null && isset($row[2]) && ! $this->looksNumber($row[2])) {
                        $jm = trim((string) $row[2]) ?: null;
                    }
                    foreach (array_slice($row, $jm !== null ? 3 : 2) as $cell) {
                        if (! $this->looksNumber($cell)) {
                            continue;
                        }
                        $num = $this->toFloat($cell);
                        if ($kolicina === null) {
                            $kolicina = $num;
                        } elseif ($cena === null) {
                            $cena = $num;
                        } elseif ($ukupno === null) {
                            $ukupno = $num;
                        }
                    }
                }
            }

            if (($opis === null || mb_strlen($opis) < 2) && $sifra === null) {
                continue;
            }
            if ($kolicina === null && $cena === null && $ukupno === null) {
                continue;
            }

            $item = $this->makeItem(
                $sifra,
                $rb,
                $opis,
                $jm,
                $kolicina,
                $cena,
                $ukupno,
                $provider,
                'table',
                $page
            );
            if ($item !== null) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int>
     */
    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $h) {
            $h = preg_replace('/\s+/u', ' ', $h) ?? $h;
            if (preg_match('/^(rb|r\.?\s*b\.?|redni|br\.?|poz|pozicija)$/u', $h)) {
                $map['rb'] ??= $i;
            } elseif (preg_match('/sifra|šifra|oznaka/u', $h)) {
                $map['sifra'] ??= $i;
            } elseif (preg_match('/opis|naziv|stavka|radov/u', $h)) {
                $map['opis'] ??= $i;
            } elseif (preg_match('/^(jm|j\.?\s*m\.?|jedinica|mere)$/u', $h)) {
                $map['jm'] ??= $i;
            } elseif (preg_match('/kolicina|količina|kol\.?/u', $h)) {
                $map['kolicina'] ??= $i;
            } elseif (preg_match('/^(jc|cena|jed\.?\s*cena|jedinicna)/u', $h)) {
                $map['cena'] ??= $i;
            } elseif (preg_match('/ukupno|vrednost|iznos/u', $h)) {
                $map['ukupno'] ??= $i;
            }
        }

        return $map;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fromPlainText(string $text, string $provider): array
    {
        $out = [];
        foreach ($this->mergeOcrLines($text) as $line) {
            $item = $this->parseLine($line, $provider);
            if ($item !== null) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function mergeOcrLines(string $text): array
    {
        $raw = preg_split('/\R/u', $text) ?: [];
        $merged = [];
        $buf = '';
        $flush = function () use (&$buf, &$merged) {
            $t = trim(preg_replace('/\s+/u', ' ', $buf) ?? '');
            if ($t !== '') {
                $merged[] = $t;
            }
            $buf = '';
        };

        foreach ($raw as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            $isJmOnly = (bool) preg_match('/^(?:'.self::JM.')\.?$/iu', $line);
            $isNumsOnly = (bool) preg_match('/^[\d.,\s]+$/u', $line);
            $startsNewPos = (bool) preg_match('/^\d+(?:\.\d+){0,6}\b/u', $line);

            if ($buf === '') {
                $buf = $line;
                continue;
            }
            if ($isJmOnly || $isNumsOnly) {
                $buf .= ' '.$line;
                continue;
            }
            if ($startsNewPos) {
                $flush();
                $buf = $line;
                continue;
            }
            $buf .= ' '.$line;
        }
        $flush();

        return $merged;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseLine(string $line, string $provider): ?array
    {
        if ($line === '' || mb_strlen($line) < 8) {
            return null;
        }
        $lower = mb_strtolower($line);
        if (preg_match('/\b(rekapitulacija|potpis|pdv|ukupno sa pdv|žiro)\b/u', $lower)) {
            return null;
        }

        // A) opis [JM] količina cena [ukupno]
        if (preg_match(
            '/^(.*?)(?:\s+('.self::JM.')\.?)?\s+([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/iu',
            $line,
            $m
        )) {
            $head = trim($m[1] ?? '');
            $jm = isset($m[2]) && $m[2] !== '' ? trim($m[2]) : null;
            $n1 = $this->toFloat($m[3] ?? null);
            $n2 = $this->toFloat($m[4] ?? null);
            $n3 = isset($m[5]) ? $this->toFloat($m[5]) : null;
            if ($n1 !== null && $n2 !== null) {
                return $this->itemFromHead(
                    $head,
                    $jm,
                    $n1,
                    $n3 !== null ? $n2 : null,
                    $n3 ?? $n2,
                    $provider
                );
            }
        }

        // B) opis JM količina (bez cene) — često u tehničkim listovima / predmerima
        if (preg_match(
            '/^(.*?)\s+('.self::JM.')\.?\s+([\d.,]+)\s*$/iu',
            $line,
            $m
        )) {
            $head = trim($m[1] ?? '');
            $jm = trim($m[2] ?? '');
            $qty = $this->toFloat($m[3] ?? null);
            if ($qty !== null && $head !== '') {
                return $this->itemFromHead($head, $jm !== '' ? $jm : null, $qty, null, null, $provider);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function itemFromHead(
        string $head,
        ?string $jm,
        ?float $kolicina,
        ?float $cena,
        ?float $ukupno,
        string $provider,
    ): ?array {
        $sifra = null;
        $opis = $head;
        if (preg_match('/^(\d+(?:\.\d+){0,6})\s+(.+)$/u', $head, $hm)) {
            $sifra = $hm[1];
            $opis = trim($hm[2]);
        }

        return $this->makeItem(
            PredmerSifra::normalize($sifra),
            $sifra,
            $opis,
            $jm,
            $kolicina,
            $cena,
            $ukupno,
            $provider,
            'regex',
            null
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function makeItem(
        ?string $sifra,
        ?string $rb,
        ?string $opis,
        ?string $jm,
        ?float $kolicina,
        ?float $cena,
        ?float $ukupno,
        string $provider,
        string $path,
        ?int $page,
    ): ?array {
        $opis = $opis !== null ? trim(preg_replace('/\s+/u', ' ', $opis) ?? '') : null;
        if (($opis === null || mb_strlen($opis) < 2) && $sifra === null && $rb === null) {
            return null;
        }

        $key = PredmerPositionKey::opisKey($opis)
            ?? PredmerPositionKey::sifraKey($sifra)
            ?? PredmerPositionKey::rbKey($rb);
        if ($key === null) {
            return null;
        }

        return [
            'sifra' => $sifra,
            'redni_broj' => $rb,
            'opis' => $opis,
            'jm' => $jm,
            'jedinica' => $jm,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'match_key' => $key,
            'provider' => $provider,
            'extract_path' => $path,
            'page' => $page,
        ];
    }

    private function looksNumber(mixed $v): bool
    {
        return $this->toFloat($v) !== null;
    }

    private function toFloat(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = trim((string) $v);
        $s = str_replace([' ', "\xc2\xa0"], '', $s);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/u', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',') && ! str_contains($s, '.')) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
        if (! is_numeric($s)) {
            return null;
        }

        return (float) $s;
    }
}
