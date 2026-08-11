<?php

namespace App\Services\OfferComparison;

use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Facades\Log;

/**
 * Izvlačenje stavki iz PDF ponude (native tekst ili OCR).
 * Match: šifra/rb, a ako nema — po opisu pozicije.
 */
class OfferPdfItemsParser
{
    private const JM = 'm2|m²|m3|m³|m1|m¹|kom|kg|t|h|ls|pauš|paus|set|kom\.|km|a|ha';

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
        $candidates = $this->mergeOcrLines($text);

        $out = [];
        $seen = [];

        foreach ($candidates as $line) {
            $item = $this->parseLine($line);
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
                'sample' => mb_substr($text, 0, 600),
                'merged_lines' => count($candidates),
            ]);
            throw new \RuntimeException(
                'OCR/tekst iz PDF-a postoji ('.mb_strlen($text).' znakova), ali nisu prepoznate stavke '
                .'(šifra/rb ili opis + cene). Za pouzdano poređenje dostavi Excel verziju ponude.'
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

        $native = '';
        try {
            $native = trim($this->pdf->extractNativeOnly($path));
        } catch (\Throwable $e) {
            Log::info('Offer PDF: native extract nije uspeo', ['error' => $e->getMessage()]);
        }

        if (mb_strlen($native) >= $minChars) {
            return $native;
        }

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
     * OCR često lomi redove — spoji JM / brojeve sa prethodnim opisom.
     *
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
            $isNumsOnly = (bool) preg_match('/^[\d.,\s]+$/u', $line) && $this->countNumbers($line) >= 1;
            $startsNewPos = (bool) preg_match('/^\d+(?:\.\d+){0,6}\b/u', $line);

            if ($buf === '') {
                $buf = $line;
                continue;
            }

            if ($isJmOnly || $isNumsOnly) {
                $buf .= ' '.$line;
                // Ako već imamo 2+ broja na kraju — zatvori stavku
                if ($this->trailingNumberCount($buf) >= 2) {
                    $flush();
                }
                continue;
            }

            if ($startsNewPos && $this->trailingNumberCount($buf) >= 2) {
                $flush();
                $buf = $line;
                continue;
            }

            // Novi opisni red bez šifre — ako buf već izgleda kao gotova stavka, flush
            if ($this->trailingNumberCount($buf) >= 2 && preg_match('/^[\p{L}]/u', $line)) {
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
     * @return array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}|null
     */
    private function parseLine(string $line): ?array
    {
        if ($line === '' || mb_strlen($line) < 8) {
            return null;
        }
        $lower = mb_strtolower($line);
        if (preg_match('/\b(rekapitulacija|potpis|mesto i datum|ponuda br|žiro|tekuci racun|tekuci račun|pdv|ukupno sa pdv)\b/u', $lower)) {
            return null;
        }

        // Traži 2–3 broja na kraju (količina/cena/ukupno)
        if (! preg_match(
            '/^(.*?)(?:\s+('.self::JM.')\.?)?\s+([\d.,]+)\s+([\d.,]+)(?:\s+([\d.,]+))?\s*$/iu',
            $line,
            $m
        )) {
            return null;
        }

        $head = trim($m[1] ?? '');
        $jm = isset($m[2]) && $m[2] !== '' ? trim($m[2]) : null;
        $n1 = $this->toFloat($m[3] ?? null);
        $n2 = $this->toFloat($m[4] ?? null);
        $n3 = isset($m[5]) ? $this->toFloat($m[5]) : null;

        if ($n1 === null || $n2 === null) {
            return null;
        }

        // Opciona šifra/rb na početku
        $sifra = null;
        $opis = $head;
        if (preg_match('/^(\d+(?:\.\d+){0,6})\s+(.+)$/u', $head, $hm)) {
            $sifra = $hm[1];
            $opis = trim($hm[2]);
        }

        $opis = preg_replace('/\s+/u', ' ', $opis) ?: '';
        // Skini JM ako je ostao u opisu
        if ($jm === null && preg_match('/^(.*)\s+('.self::JM.')\.?$/iu', $opis, $om)) {
            $opis = trim($om[1]);
            $jm = $om[2];
        }

        if (mb_strlen($opis) < 3 && $sifra === null) {
            return null;
        }

        // Filtriraj "Ukupno ..." redove koji nisu pozicije
        if (preg_match('/^\s*ukupno\b/iu', $opis) && $sifra === null) {
            return null;
        }

        if ($n3 !== null) {
            $kolicina = $n1;
            $cena = $n2;
            $ukupno = $n3;
        } else {
            // 2 broja: češće količina + jed. cena (ili cena + ukupno)
            if ($n1 > 0 && $n2 / max($n1, 1e-9) > 5 && $n2 > 50) {
                // verovatno količina + ukupno bez jed. cene
                $kolicina = $n1;
                $ukupno = $n2;
                $cena = round($n2 / $n1, 4);
            } else {
                $kolicina = $n1;
                $cena = $n2;
                $ukupno = round($n1 * $n2, 4);
            }
        }

        $rb = $sifra !== null ? PredmerPositionKey::pozicijaPredmeraInt($sifra) : null;
        $key = PredmerPositionKey::sifraKey($sifra)
            ?? PredmerPositionKey::rbKey($sifra)
            ?? PredmerPositionKey::opisKey($opis);

        if ($key === null) {
            return null;
        }

        return [
            'match_key' => $key,
            'sifra' => $sifra,
            'redni_broj' => $rb !== null ? (string) $rb : null,
            'opis' => $opis !== '' ? $opis : null,
            'jm' => $jm,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
        ];
    }

    private function trailingNumberCount(string $line): int
    {
        if (! preg_match('/(?:([\d.,]+)\s*){1,4}$/u', $line, $m)) {
            return 0;
        }

        return $this->countNumbers($m[0]);
    }

    private function countNumbers(string $s): int
    {
        preg_match_all('/\d+(?:[.,]\d+)*/u', $s, $m);

        return count($m[0] ?? []);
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
