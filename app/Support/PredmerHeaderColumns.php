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

        if (
            str_contains($slug, 'cena')
            || str_contains($slug, 'price')
            || str_contains($slug, 'jc')
            || str_contains($name, 'jedinič')
            || str_contains($name, 'jedinic')
        ) {
            return 'cena';
        }

        if (
            str_contains($slug, 'isporuka')
            || str_contains($slug, 'rok')
            || str_contains($name, 'isporuk')
        ) {
            return 'isporuka';
        }

        if (
            $slug === 'jm'
            || str_contains($slug, 'jedinica')
            || str_contains($name, 'j.m')
            || $name === 'j.m.'
        ) {
            return 'jm';
        }

        return 'other';
    }

    /** Polje ručne pozicije: vrsta kolone, pa šifra i redni broj. */
    public static function field(string $label): string
    {
        $kind = self::kind($label);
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
