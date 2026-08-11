<?php

namespace App\Services\OfferComparison;

use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Facades\Log;

/**
 * Heurističko izvlačenje stavki (šifra/rb, količina, cena, ukupno) iz PDF ponude.
 * Tekstualni PDF → native extract; sken → obavezno PaddleOCR (jasna greška ako nije dostupan).
 */
class OfferPdfItemsParser
{
    public function __construct(
        private readonly PdfTextExtractor $pdf,
        private readonly PaddleOcrClient $ocr,
    ) {}

    /**
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}>
     */
    public function parse(string $path): array
    {
        $text = $this->resolveText($path);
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
                'OCR/tekst iz PDF-a postoji ('.mb_strlen($text).' znakova), ali nisu prepoznate stavke '
                .'(šifra/rb + cene). Za pouzdano poređenje dostavi Excel verziju ponude.'
            );
        }

        usort($out, function ($a, $b) {
            return PredmerSifra::compare($a['sifra'] ?? $a['redni_broj'], $b['sifra'] ?? $b['redni_broj']);
        });

        return $out;
    }

    private function resolveText(string $path): string
    {
        $minChars = (int) config('ai.paddleocr.min_chars', 80);

        // 1) Native tekstualni sloj (bez OCR-a)
        $native = '';
        try {
            $native = trim($this->pdf->extractNativeOnly($path));
        } catch (\Throwable $e) {
            Log::info('Offer PDF: native extract nije uspeo', ['error' => $e->getMessage()]);
        }

        if (mb_strlen($native) >= $minChars) {
            return $native;
        }

        // 2) Sken / prazan tekst → obavezno OCR, sa jasnom greškom
        if (! $this->ocr->enabled()) {
            throw new \RuntimeException(
                'PDF „'.basename($path).'” je sken (nema tekstualnog sloja). '
                .'PaddleOCR nije uključen na serveru (PADDLEOCR_ENABLED). '
                .'Uključi OCR ili uploaduj Excel verziju ponude.'
            );
        }

        try {
            $result = $this->ocr->ocrFile($path, basename($path), [
                'max_pages' => (int) config('ai.paddleocr.max_pages', 40),
                'dpi' => (int) config('ai.paddleocr.dpi', 150),
            ]);
            $ocrText = trim((string) ($result['text'] ?? ''));
        } catch (PaddleOcrException $e) {
            throw new \RuntimeException(
                'PDF „'.basename($path).'” je sken. '.$e->getMessage()
                .' Alternativa: uploaduj Excel verziju ponude i ponovo pokreni poređenje.',
                0,
                $e
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'PDF „'.basename($path).'” je sken, a OCR nije uspeo: '.$e->getMessage()
                .' Alternativa: Excel verzija ponude.',
                0,
                $e
            );
        }

        if ($ocrText === '') {
            throw new \RuntimeException(
                'PaddleOCR je odgovorio, ali nije pročitao tekst iz „'.basename($path).'”. '
                .'Proveri kvalitet skena ili dostavi Excel verziju.'
            );
        }

        if ($native !== '' && ! str_contains($ocrText, $native)) {
            return $native."\n\n".$ocrText;
        }

        return $ocrText;
    }

    /**
     * @return array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function parseLine(string $line): ?array
    {
        if ($line === '' || mb_strlen($line) < 6) {
            return null;
        }
        $lower = mb_strtolower($line);
        if (preg_match('/\b(ukupno|rekapitulacija|potpis|mesto i datum|ponuda br)\b/u', $lower)) {
            if (! preg_match('/^\d/u', $line)) {
                return null;
            }
        }

        if (! preg_match(
            '/^(\d+(?:\.\d+){0,6})\s+(.+?)\s+([A-Za-zčćžšđČĆŽŠĐ%\/\.]{1,12})?\s*([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/u',
            $line,
            $m
        )) {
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

        if ($n3 !== null) {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = $n3;
        } else {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = round($n1 * $n2, 4);
        }

        $key = PredmerPositionKey::sifraKey($sifra)
            ?? PredmerPositionKey::rbKey($sifra);
        if ($key === null) {
            return null;
        }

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
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/u', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/u', $s)) {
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
