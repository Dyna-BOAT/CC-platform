<?php

namespace App\Services\Predmer;

use App\Support\LocalizedNumber;

/**
 * Heuristika: tekst predmera/predračuna (native PDF ili OCR) → ćelije kao iz Excel-a.
 */
class PredmerPdfLineParser
{
    private const JM = 'm2|m²|m3|m³|m1|m¹|m\'|kom|komad|kg|t|h|sat|ls|pau[sš]|paus|set|kpl|komplet|l|lit|fm|jm|m(?![a-zA-Z0-9²3])';

    /**
     * @return list<array{poz: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}>
     */
    public function parse(string $text): array
    {
        $merged = $this->mergeBrokenLines($text);
        $out = [];
        $seen = [];

        foreach ($merged as $line) {
            $item = $this->parseLine($line);
            if ($item === null) {
                continue;
            }
            $key = mb_strtolower(trim(($item['poz'] ?? '').'|'.$item['opis'].'|'.($item['jm'] ?? '').'|'.(string) ($item['kolicina'] ?? '')));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
            if (count($out) >= 800) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public function mergeBrokenLines(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $raw = preg_split('/\n+/u', $normalized) ?: [];
        $lines = [];
        foreach ($raw as $line) {
            $line = str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $line);
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $merged = [];
        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            $next = $lines[$i + 1] ?? null;
            if (
                $next !== null
                && ! $this->lineHasQuantityTail($line)
                && $this->lineLooksLikeJmQty($next)
                && mb_strlen($line) >= 3
                && mb_strlen($line) <= 220
            ) {
                $merged[] = trim($line.' '.$next);
                $i++;
                continue;
            }
            $merged[] = $line;
        }

        return $merged;
    }

    /**
     * @return array{poz: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    public function parseLine(string $line): ?array
    {
        $line = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
        if ($line === '' || mb_strlen($line) < 6 || mb_strlen($line) > 400) {
            return null;
        }
        if ($this->isNoise($line)) {
            return null;
        }

        $qtyRow = $this->parseQuantityLine($line);
        if ($qtyRow !== null) {
            return $qtyRow;
        }

        return $this->parsePricedLine($line);
    }

    private function jmPattern(): string
    {
        return '(?:'.self::JM.')';
    }

    private function isNoise(string $line): bool
    {
        $lower = mb_strtolower($line);
        if (preg_match('/(?:telefon|tel\.?\s*:|fax|e-?mail|www\.|http|@|\+381)/iu', $lower)) {
            return true;
        }
        if (preg_match('/^\s*(?:rekapitulacija|pdv|stranica|page|bez\s+pdv|sa\s+pdv|napomena|potpis|mesto i datum|ponuda br)\b/iu', $lower)) {
            return true;
        }
        if (preg_match('/^\s*ukupno\b/iu', $lower) && ! preg_match('/^\d/u', $line)) {
            return true;
        }

        return false;
    }

    private function lineLooksLikeJmQty(string $line): bool
    {
        $jm = $this->jmPattern();
        $num = $this->numPattern();
        $t = trim($line);

        return (bool) preg_match('/^'.$jm.'\.?\s+'.$num.'\s*$/iu', $t)
            || (bool) preg_match('/^'.$num.'\s+'.$jm.'\.?\s*$/iu', $t);
    }

    private function lineHasQuantityTail(string $line): bool
    {
        $jm = $this->jmPattern();
        $num = $this->numPattern();

        return (bool) preg_match('/\b'.$jm.'\.?\s+'.$num.'\s*$/iu', $line)
            || (bool) preg_match('/\s+'.$num.'\s+'.$jm.'\.?\s*$/iu', $line);
    }

    private function numPattern(): string
    {
        return '((?:\d{1,3}(?:[.\s]\d{3})+|\d+)(?:[,.]\d{1,4})?)';
    }

    /**
     * @return array{poz: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function parseQuantityLine(string $line): ?array
    {
        $jm = $this->jmPattern();
        $num = $this->numPattern();
        $sifra = '(\d+(?:\.\d+){0,5}|[A-Za-z]\d{0,3}(?:[.\-\/]\d+){0,3})';

        if (preg_match('/^(?:'.$sifra.'\s+)?(.+?)\s+('.$jm.')\.?\s+'.$num.'\s*$/iu', $line, $m)) {
            return $this->buildRow($m[1] ?? null, $m[2] ?? '', $m[3] ?? null, $m[4] ?? null);
        }

        if (preg_match('/^(?:'.$sifra.'\s+)?(.+?)\s+'.$num.'\s+('.$jm.')\.?\s*$/iu', $line, $m)) {
            return $this->buildRow($m[1] ?? null, $m[2] ?? '', $m[4] ?? null, $m[3] ?? null);
        }

        return null;
    }

    /**
     * Predračun: opis + [JM] + količina + cena [+ ukupno].
     *
     * @return array{poz: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function parsePricedLine(string $line): ?array
    {
        $jm = $this->jmPattern();
        if (! preg_match(
            '/^(.*?)(?:\s+('.$jm.')\.?)?\s+([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/iu',
            $line,
            $m
        )) {
            return null;
        }

        $head = trim($m[1] ?? '');
        $jedinica = isset($m[2]) && $m[2] !== '' ? trim($m[2]) : null;
        $n1 = LocalizedNumber::parse($m[3] ?? null);
        $n2 = LocalizedNumber::parse($m[4] ?? null);
        $n3 = isset($m[5]) ? LocalizedNumber::parse($m[5]) : null;
        if ($n1 === null || $n2 === null || $n1 <= 0) {
            return null;
        }

        $poz = null;
        $opis = $head;
        if (preg_match('/^(\d+(?:\.\d+){0,5})\s+(.+)$/u', $head, $hm)) {
            $poz = $hm[1];
            $opis = trim($hm[2]);
        }

        if ($jedinica === null && preg_match('/^(.*)\s+('.$jm.')\.?$/iu', $opis, $om)) {
            $opis = trim($om[1]);
            $jedinica = $om[2];
        }

        if (mb_strlen($opis) < 3 && $poz === null) {
            return null;
        }

        if ($n3 !== null) {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = $n3;
        } else {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = round($n1 * $n2, 4);
        }

        return $this->buildRow($poz, $opis, $jedinica, $kolicina, $cena, $ukupno);
    }

    /**
     * @return array{poz: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function buildRow(
        mixed $poz,
        string $opis,
        mixed $jm,
        mixed $qtyRaw,
        ?float $cena = null,
        ?float $ukupno = null
    ): ?array {
        $opis = trim(preg_replace('/\s+/u', ' ', $opis) ?? '', " \t-–—:|");
        if ($opis === '' || mb_strlen($opis) < 2) {
            return null;
        }
        if (preg_match('/^(?:opis|naziv|poz\.?|r\.?\s*br\.?)$/iu', $opis)) {
            return null;
        }

        $kolicina = is_float($qtyRaw) || is_int($qtyRaw)
            ? (float) $qtyRaw
            : LocalizedNumber::parse($qtyRaw);
        if ($kolicina === null || $kolicina <= 0) {
            return null;
        }

        $jedinica = $jm !== null && trim((string) $jm) !== ''
            ? mb_strtolower(str_replace([' ', 'm²', 'm³'], ['', 'm2', 'm3'], trim((string) $jm)))
            : null;
        $pozNorm = trim((string) ($poz ?? ''));
        if ($pozNorm === '' || preg_match('/^(opis|poz)$/iu', $pozNorm)) {
            $pozNorm = null;
        }

        return [
            'poz' => $pozNorm,
            'opis' => mb_substr($opis, 0, 1000),
            'jm' => $jedinica,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
        ];
    }
}
