<?php

namespace App\Support;

/**
 * Kolone predmera / ponude od opisa pozicije nadalje (isti nazivi u headeru).
 */
class PredmerHeaderColumns
{
    /**
     * @param  list<mixed>  $headers
     */
    public static function opisIndex(array $headers): ?int
    {
        foreach ($headers as $index => $label) {
            if (self::kind(self::scalarLabel($label)) === 'opis') {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * Kolone od opisa pozicije (uključujući opis) — za header ponude.
     *
     * @param  list<mixed>  $headers
     * @return list<array{index: int, label: string, kind: string}>
     */
    public static function fromOpis(array $headers): array
    {
        $headers = array_values($headers);
        if ($headers === []) {
            return self::legacyBidColumns();
        }

        $start = self::opisIndex($headers);
        if ($start === null) {
            // Ako nema eksplicitnog opisa, uzmi sve kolone (bolje nego fiksiranih 5).
            $start = 0;
        }

        $out = [];
        for ($i = $start; $i < count($headers); $i++) {
            $label = self::scalarLabel($headers[$i]);
            $out[] = [
                'index' => $i,
                'label' => $label !== '' ? $label : 'Kolona '.($i + 1),
                'kind' => self::kind($label),
            ];
        }

        return $out !== [] ? $out : self::legacyBidColumns();
    }

    public static function scalarLabel(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $value)) ?? '');
        }
        if (is_array($value)) {
            $parts = [];
            array_walk_recursive($value, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });

            return trim(implode(' ', $parts));
        }

        return '';
    }

    public static function headerKey(mixed $value): string
    {
        $label = self::scalarLabel($value);
        if ($label === '') {
            return '';
        }

        return \Illuminate\Support\Str::slug(mb_strtolower($label), '_');
    }

    /**
     * @param  list<mixed>  $headers
     */
    public static function matchingHeaderIndex(array $headers, mixed $label): ?int
    {
        $key = self::headerKey($label);
        if ($key === '') {
            return null;
        }

        foreach (array_values($headers) as $index => $header) {
            if (self::headerKey($header) === $key) {
                return $index;
            }
        }

        return null;
    }

    public static function cellValuesDiffer(mixed $left, mixed $right): bool
    {
        $leftText = self::normalizeCellText($left);
        $rightText = self::normalizeCellText($right);
        if ($leftText === $rightText) {
            return false;
        }
        if ($leftText === '' || $rightText === '') {
            return true;
        }

        if (preg_match('/^[+-]?[\d\s.,]+$/u', $leftText) && preg_match('/^[+-]?[\d\s.,]+$/u', $rightText)) {
            $leftNumber = \App\Support\LocalizedNumber::parse($leftText);
            $rightNumber = \App\Support\LocalizedNumber::parse($rightText);
            if ($leftNumber !== null && $rightNumber !== null) {
                return abs($leftNumber - $rightNumber) > 0.0000001;
            }
        }

        return true;
    }

    private static function normalizeCellText(mixed $value): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        $text = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], ' ', (string) $value);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @return list<array{index: int, label: string, kind: string}>
     */
    public static function legacyBidColumns(): array
    {
        return [
            ['index' => 0, 'label' => 'opis', 'kind' => 'opis'],
            ['index' => 1, 'label' => 'kol.', 'kind' => 'kolicina'],
            ['index' => 2, 'label' => 'jc', 'kind' => 'cena'],
            ['index' => 3, 'label' => 'uk.', 'kind' => 'ukupno'],
            ['index' => 4, 'label' => 'isporuka', 'kind' => 'isporuka'],
        ];
    }

    /**
     * Ručna kalkulacija nema kolonu opisa radova u gridu ponude.
     *
     * @param  list<array{index: int, label: string, kind: string}>  $bidColumns
     * @return list<array{index: int, label: string, kind: string}>
     */
    public static function forBidDisplay(array $bidColumns, bool $isRucnaKalkulacija): array
    {
        if (! $isRucnaKalkulacija) {
            return array_values($bidColumns);
        }

        return array_values(array_filter(
            $bidColumns,
            static fn ($col) => ($col['kind'] ?? '') !== 'opis'
        ));
    }

    public static function kind(string $label): string
    {
        $name = mb_strtolower(trim($label));
        if ($name === '') {
            return 'other';
        }
        $slug = \Illuminate\Support\Str::slug($name, '_');

        if (
            str_contains($slug, 'opis')
            || str_contains($slug, 'naziv')
            || str_contains($slug, 'aktivnost')
            || str_contains($name, 'pozicij')
        ) {
            // „pozicija” bez opisa često je rb — ne tretiraj kao opis ako je samo rb/šifra
            if (
                (str_contains($slug, 'redni') || $slug === 'rb' || str_contains($slug, 'sifra'))
                && ! str_contains($slug, 'opis')
                && ! str_contains($slug, 'naziv')
            ) {
                return 'other';
            }

            return 'opis';
        }

        if (
            str_contains($slug, 'kolicina')
            || $slug === 'kol'
            || str_contains($name, 'količ')
            || str_contains($name, 'kolic')
        ) {
            return 'kolicina';
        }

        if (
            str_contains($slug, 'ukupno')
            || in_array($slug, ['vrednost', 'iznos'], true)
            || str_contains($name, 'ukupn')
        ) {
            return 'ukupno';
        }

        // JM pre cene: „jedinica” sadrži „jedinic”, što bi inače pogrešno dalo cena.
        if (
            $slug === 'jm'
            || str_contains($slug, 'jedinica')
            || str_contains($name, 'j.m')
            || $name === 'j.m.'
        ) {
            return 'jm';
        }

        if (
            str_contains($slug, 'isporuka')
            || str_contains($slug, 'rok')
            || str_contains($name, 'isporuk')
        ) {
            return 'isporuka';
        }

        // „jediničn*” (jedinična), ne „jedinic” — da ne pokupi „jedinica mere”.
        $looksLikePrice = str_contains($slug, 'cena')
            || str_contains($slug, 'price')
            || str_contains($slug, 'jc')
            || str_contains($name, 'jediničn')
            || str_contains($name, 'jedinicn')
            || str_contains($slug, 'jedinicn');
        if ($looksLikePrice) {
            $isRad = str_contains($slug, 'rad')
                || str_contains($name, 'izvođen')
                || str_contains($name, 'izvodjen')
                || str_contains($name, 'rada');
            $isMat = str_contains($slug, 'materij')
                || str_contains($name, 'materij');
            if ($isRad && ! $isMat) {
                return 'cena_rad';
            }
            if ($isMat && ! $isRad) {
                return 'cena_materijal';
            }

            return 'cena';
        }

        return 'other';
    }

    public static function isUnitPriceKind(string $kind): bool
    {
        return in_array($kind, ['cena', 'cena_rad', 'cena_materijal'], true);
    }

    /** Polje ručne pozicije: vrsta kolone, pa šifra i redni broj. */
    public static function field(string $label): string
    {
        $kind = self::kind($label);
        if (self::isUnitPriceKind($kind)) {
            return 'cena';
        }
        if ($kind !== 'other') {
            return $kind;
        }

        $slug = \Illuminate\Support\Str::slug(mb_strtolower(trim($label)), '_');
        if ($slug === '') {
            return 'other';
        }
        if (str_contains($slug, 'sifr')) {
            return 'sifra';
        }
        if ($slug === 'rb' || str_contains($slug, 'redni')) {
            return 'redni_broj';
        }

        return 'other';
    }
}
