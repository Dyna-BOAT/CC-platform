<?php

namespace App\Services\DirectorVoice;

/**
 * Iznosi i brojevi za glas: „328,50” → „tristo dvadeset osam zarez pedeset”, ne cifra po cifra.
 */
class SerbianAmountSpeech
{
    /** @var list<string> */
    private const ONES = [
        'nula', 'jedan', 'dva', 'tri', 'četiri', 'pet', 'šest', 'sedam', 'osam', 'devet',
        'deset', 'jedanaest', 'dvanaest', 'trinaest', 'četrnaest', 'petnaest',
        'šesnaest', 'sedamnaest', 'osamnaest', 'devetnaest',
    ];

    /** @var array<int, string> */
    private const TENS = [
        2 => 'dvadeset',
        3 => 'trideset',
        4 => 'četrdeset',
        5 => 'pedeset',
        6 => 'šezdeset',
        7 => 'sedamdeset',
        8 => 'osamdeset',
        9 => 'devedeset',
    ];

    /** @var array<int, string> */
    private const HUNDREDS = [
        1 => 'sto',
        2 => 'dvesto',
        3 => 'tristo',
        4 => 'četiristo',
        5 => 'petsto',
        6 => 'šesto',
        7 => 'sedamsto',
        8 => 'osamsto',
        9 => 'devetsto',
    ];

    /**
     * Novčani iznos za govor (ceo broj + decimalni deo).
     */
    public function money(float $amount, string $currency = ''): string
    {
        $negative = $amount < 0;
        $amount = abs($amount);
        $whole = (int) floor($amount + 1e-9);
        $cents = (int) round(($amount - $whole) * 100);
        if ($cents === 100) {
            $whole++;
            $cents = 0;
        }

        $words = $this->integer($whole);
        $cur = $this->currencyWords($currency);
        if ($cur !== '') {
            $words .= ' '.$cur;
        }
        if ($cents > 0) {
            $frac = $this->integer($cents);
            if ($cur !== '') {
                $subunit = str_contains($cur, 'dinar') ? 'pari' : 'centi';
                $words .= ' i '.$frac.' '.$subunit;
            } else {
                $words .= ' zarez '.$frac;
            }
        }

        return ($negative ? 'minus ' : '').$words;
    }

    /**
     * Ceo broj 0…999_999_999_999 → reči.
     */
    public function integer(int $n): string
    {
        if ($n < 0) {
            return 'minus '.$this->integer(abs($n));
        }
        if ($n < 20) {
            return self::ONES[$n];
        }
        if ($n < 100) {
            $t = intdiv($n, 10);
            $o = $n % 10;

            return self::TENS[$t].($o > 0 ? ' '.self::ONES[$o] : '');
        }
        if ($n < 1000) {
            $h = intdiv($n, 100);
            $rest = $n % 100;

            return self::HUNDREDS[$h].($rest > 0 ? ' '.$this->integer($rest) : '');
        }
        if ($n < 1_000_000) {
            $th = intdiv($n, 1000);
            $rest = $n % 1000;
            $prefix = $this->thousandsPrefix($th);

            return $prefix.($rest > 0 ? ' '.$this->integer($rest) : '');
        }
        if ($n < 1_000_000_000) {
            $m = intdiv($n, 1_000_000);
            $rest = $n % 1_000_000;
            $prefix = $this->millionsPrefix($m);

            return $prefix.($rest > 0 ? ' '.$this->integer($rest) : '');
        }

        $b = intdiv($n, 1_000_000_000);
        $rest = $n % 1_000_000_000;
        $prefix = $b === 1 ? 'jedna milijarda' : ($b < 5 ? $this->integer($b).' milijarde' : $this->integer($b).' milijardi');

        return $prefix.($rest > 0 ? ' '.$this->integer($rest) : '');
    }

    /**
     * U tekstu zameni iznose tipa 12.500,50 / 12500.50 / 328,5 rečima.
     */
    public function replaceAmountsInText(string $text): string
    {
        // 1.234.567,89 ili 1234,89 ili 1.234
        return preg_replace_callback(
            '/(?<![\p{L}\d])(\d{1,3}(?:\.\d{3})+|\d+)([.,]\d{1,2})?(?!\d)/u',
            function (array $m): string {
                $intPart = str_replace('.', '', $m[1]);
                $frac = isset($m[2]) ? substr($m[2], 1) : '';
                if (! ctype_digit($intPart)) {
                    return $m[0];
                }
                // Ne diraj male cele brojeve koji su verovatno rb/šifra (1–20 bez decimala)
                $n = (int) $intPart;
                if ($frac === '' && $n <= 20 && ! str_contains($m[1], '.')) {
                    return $m[0];
                }
                $amount = (float) ($intPart.($frac !== '' ? '.'.$frac : ''));
                // Vrlo veliki ID / PIB (9+ cifara bez separatora) — ostavi
                if ($frac === '' && ! str_contains($m[1], '.') && strlen($intPart) >= 9) {
                    return $m[0];
                }

                return $this->money($amount, '');
            },
            $text
        ) ?? $text;
    }

    /**
     * Engleski / mešoviti naziv firme za govor (ne slovo po slovo).
     */
    public function companyName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return $name;
        }

        // ALL CAPS → Title Case da TTS ne speluje
        if (preg_match('/^[\p{L}\d .,&\-\'\/]+$/u', $name)
            && mb_strtoupper($name, 'UTF-8') === $name
            && preg_match('/\p{L}{3,}/u', $name)
        ) {
            $name = mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        }

        // Pravne forme kao JEDNA reč — "d o o" TTS čita slovo po slovo
        $replacements = [
            '/\bd\.?\s*o\.?\s*o\.?\b/iu' => 'doo',
            '/\ba\.?\s*d\.?\b/iu' => 'ade',
            '/\bltd\.?\b/iu' => 'limited',
            '/\bllc\.?\b/iu' => 'el-el-si',
            '/\bgmbh\b/iu' => 'ge-em-be-ha',
            '/\binc\.?\b/iu' => 'inkorporated',
            '/\bco\.?\b/iu' => 'kompani',
            '/\b&\b/u' => ' i ',
            '/\bdoo\b/iu' => 'doo',
        ];
        foreach ($replacements as $pattern => $rep) {
            $name = preg_replace($pattern, $rep, $name) ?? $name;
        }

        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    /**
     * U dužem tekstu omekšaj ALL CAPS nazive firmi (2+ reči velikim slovima).
     */
    public function softenCompanyNamesInText(string $text): string
    {
        return preg_replace_callback(
            '/\b(?:[\p{Lu}]{2,}(?:\s+|-)?){2,}[\p{Lu}\d.&\/\-]{2,}\b/u',
            function (array $m): string {
                return $this->companyName($m[0]);
            },
            $text
        ) ?? $text;
    }

    private function thousandsPrefix(int $th): string
    {
        if ($th === 1) {
            return 'hiljadu';
        }
        if ($th === 2) {
            return 'dve hiljade';
        }
        if ($th < 5) {
            return $this->integer($th).' hiljade';
        }

        return $this->integer($th).' hiljada';
    }

    private function millionsPrefix(int $m): string
    {
        if ($m === 1) {
            return 'jedan milion';
        }
        if ($m < 5) {
            return $this->integer($m).' miliona';
        }

        return $this->integer($m).' miliona';
    }

    private function currencyWords(string $currency): string
    {
        $c = mb_strtoupper(trim($currency));
        if (in_array($c, ['EUR', '€', 'EVRO', 'EVRA'], true)) {
            return 'evra';
        }
        if (in_array($c, ['RSD', 'DIN', 'DINAR', 'DINARA'], true)) {
            return 'dinara';
        }
        if (in_array($c, ['USD', '$', 'DOLAR', 'DOLARA'], true)) {
            return 'dolara';
        }

        return $c !== '' ? mb_strtolower($c) : '';
    }
}
