<?php

namespace App\Services\DocumentAi;

/**
 * Čišćenje OCR opisa pozicija (latin šum, nosač, dužine…).
 */
class BoqOpisNormalizer
{
    public function clean(?string $opis): ?string
    {
        if ($opis === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', $opis) ?? '');
        $s = trim($s, " \t-–—:|;,");
        if ($s === '') {
            return null;
        }

        // Ukloni suffix izvora / badge teksta ako je greškom ušao u opis
        $s = preg_replace(
            '/\s*\b(?:odobrena_ponuda|odobrene\s+pozicije|pdf_boq|pdf\s+tabela|rucno|ručno|sken)\b\s*$/iu',
            '',
            $s
        ) ?? $s;
        $s = trim($s);
        if ($s === '') {
            return null;
        }

        $phraseMap = [
            'nosaa' => 'nosača',
            'nosaé' => 'nosač',
            'nosae' => 'nosač',
            'nosac' => 'nosač',
            'duZine' => 'dužine',
            'duzine' => 'dužine',
            'visina do glavnog nosaa' => 'visina do glavnog nosača',
            'Svetla visina do glavnog nosaa' => 'Svetla visina do glavnog nosača',
            'glavni nosaé' => 'glavni nosač',
            'sekundarni nosaé' => 'sekundarni nosač',
            'sekundarni nosae' => 'sekundarni nosač',
            'nosaéT' => 'nosač T',
            'nosaeT' => 'nosač T',
            'O6jekat' => 'Objekat',
            'o6jekat' => 'objekat',
            '06jekat' => 'Objekat',
            '1peko' => 'preko',
            'lpeko' => 'preko',
            'Ipeko' => 'Preko',
            '(osno)' => '(osnovni)',
            'Raster (osno)' => 'Raster (osnovni)',
        ];
        // Duže fraze prvo
        uksort($phraseMap, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($phraseMap as $from => $to) {
            $s = str_ireplace($from, $to, $s);
        }

        // é/É često = č u OCR-u građevinskih PDF-ova
        $s = str_replace(['é', 'É'], ['č', 'Č'], $s);

        // "nosačT60" / "nosaéT60" → razmak pre profila
        $s = preg_replace('/([a-zčćžšđA-ZČĆŽŠĐ])(T\d+)/u', '$1 $2', $s) ?? $s;
        $s = preg_replace('/([a-zčćžšđ])([A-ZČĆŽŠĐ])/u', '$1 $2', $s) ?? $s;

        // Broj na početku opisa tipa "4. glavni…" ostaje (redni broj u tekstu)

        // Dimenzije: "37.1m X 10.6m" → čitljivije
        if (preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*m\s*[x×X]\s*(\d+(?:[.,]\d+)?)\s*m\s*$/u', $s, $m)) {
            $s = 'Dimenzije objekta '.$this->fmtNum($m[1]).' m × '.$this->fmtNum($m[2]).' m';
        }

        // "Ukupna površina objekta" — bez izmene smisla
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        if ($s === '') {
            return null;
        }

        // Prvo slovo veliko
        $s = mb_strtoupper(mb_substr($s, 0, 1), 'UTF-8').mb_substr($s, 1);

        return mb_substr($s, 0, 1000);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function cleanItems(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $opis = $this->clean(isset($item['opis']) ? (string) $item['opis'] : null);
            if ($opis === null && empty($item['sifra']) && empty($item['redni_broj'])) {
                continue;
            }
            $item['opis'] = $opis;
            if ($opis !== null && preg_match('/^(?:ukupno|rekapitulacija|suma|pdv)\b/iu', $opis)) {
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    public static function izvorLabel(?string $izvor): string
    {
        return match (strtolower(trim((string) $izvor))) {
            'odobrena_ponuda' => 'odobrene pozicije',
            'pdf_boq', 'pdf' => 'PDF tabela',
            'sken' => 'sken',
            'rucno', '' => 'ručno',
            default => $izvor !== null && $izvor !== '' ? (string) $izvor : 'ručno',
        };
    }

    private function fmtNum(string $v): string
    {
        return str_replace(',', '.', $v);
    }
}
