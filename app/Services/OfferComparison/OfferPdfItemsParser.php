<?php

namespace App\Services\OfferComparison;

use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Facades\Log;

/**
 * Heurističko izvlačenje stavki (šifra/rb, količina, cena, ukupno) iz PDF ponude.
 * Radi najbolje na tekstualnim PDF-ovima; skenirane ide preko OCR-a (PaddleOCR).
 */
class OfferPdfItemsParser
{
    public function __construct(
        private readonly PdfTextExtractor $pdf,
    ) {}

    /**
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}>
     */
    public function parse(string $path): array
    {
        $text = trim($this->pdf->extract($path));
        if ($text === '') {
            throw new \RuntimeException(
                'PDF nema izvučenog teksta. Ako je sken, uključi PaddleOCR ili dostavi Excel verziju ponude.'
            );
        }

        $lines = preg_split('/\R/u', $text) ?: [];
        $out = [];
        $seen = [];

        foreach ($lines as $line) {
            $item = $this->parseLine(trim($line));
            if ($item === null) {
                continue;
            }
            $key = $item['match_key'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
        }

        if ($out === []) {
            Log::warning('Offer PDF: nijedna stavka nije prepoznata', [
                'path' => $path,
                'chars' => mb_strlen($text),
                'sample' => mb_substr($text, 0, 400),
            ]);
            throw new \RuntimeException(
                'Iz PDF ponude nisu prepoznate stavke (šifra/rb + cene). Probaj Excel verziju ili jasniji tekstualni PDF.'
            );
        }

        usort($out, function ($a, $b) {
            return PredmerSifra::compare($a['sifra'] ?? $a['redni_broj'], $b['sifra'] ?? $b['redni_broj']);
        });

        return $out;
    }

    /**
     * @return array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function parseLine(string $line): ?array
    {
        if ($line === '' || mb_strlen($line) < 6) {
            return null;
        }
        // Preskoči očigledne naslove / zbirove
        $lower = mb_strtolower($line);
        if (preg_match('/\b(ukupno|rekapitulacija|potpis|mesto i datum|ponuda br)\b/u', $lower)) {
            if (! preg_match('/^\d/u', $line)) {
                return null;
            }
        }

        // Tokenizuj: šifra na početku + brojevi na kraju
        // Primer: 1.2.3 Opis radova m2 12,50 1.200,00 15.000,00
        if (! preg_match(
            '/^(\d+(?:\.\d+){0,6})\s+(.+?)\s+([A-Za-zčćžšđČĆŽŠĐ%\/\.]{1,12})?\s*([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/u',
            $line,
            $m
        )) {
            // Alternativa bez JM: 1.2 Opis ... 10 100,00 1000,00
            if (! preg_match(
                '/^(\d+(?:\.\d+){0,6})\s+(.+?)\s+([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/u',
                $line,
                $m2
            )) {
                return null;
            }
            $sifra = $m2[1];
            $opis = trim($m2[2]);
            $jm = null;
            $n1 = $this->toFloat($m2[3]);
            $n2 = $this->toFloat($m2[4]);
            $n3 = isset($m2[5]) ? $this->toFloat($m2[5]) : null;
        } else {
            $sifra = $m[1];
            $opis = trim($m[2]);
            $jm = isset($m[3]) && $m[3] !== '' ? trim($m[3]) : null;
            // Ako je „jm” zapravo broj, pomeri
            if ($jm !== null && $this->toFloat($jm) !== null && preg_match('/^[\d.,]+$/', $jm)) {
                $opis = trim($opis.' '.$jm);
                $jm = null;
                $n1 = $this->toFloat($m[4]);
                $n2 = $this->toFloat($m[5]);
                $n3 = isset($m[6]) ? $this->toFloat($m[6]) : null;
            } else {
                $n1 = $this->toFloat($m[4]);
                $n2 = $this->toFloat($m[5]);
                $n3 = isset($m[6]) ? $this->toFloat($m[6]) : null;
            }
        }

        if ($n1 === null || $n2 === null) {
            return null;
        }

        // 3 broja: količina, cena, ukupno | 2 broja: cena, ukupno (ili količina, cena)
        if ($n3 !== null) {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = $n3;
        } else {
            // Ako n1*n2 ≈ nema trećeg — tretiraj kao količina + cena
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = round($n1 * $n2, 4);
        }

        $key = PredmerPositionKey::sifraKey($sifra)
            ?? PredmerPositionKey::rbKey($sifra);
        if ($key === null) {
            return null;
        }

        // Odvoji čisti rb ako je celi broj
        $rb = PredmerPositionKey::pozicijaPredmeraInt($sifra);
        $opis = preg_replace('/\s+/u', ' ', $opis) ?: null;

        return [
            'match_key' => $key,
            'sifra' => $sifra,
            'redni_broj' => $rb !== null ? (string) $rb : null,
            'opis' => $opis,
            'jm' => $jm,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
        ];
    }

    private function toFloat(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }
        $s = trim($raw);
        if ($s === '') {
            return null;
        }
        // 1.234.567,89
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/u', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/u', $s)) {
            // US-like thousands with comma
            $s = str_replace(',', '', $s);
        } elseif (str_contains($s, ',') && ! str_contains($s, '.')) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(' ', '', $s);
        }

        if (! is_numeric($s)) {
            return null;
        }

        return (float) $s;
    }
}
