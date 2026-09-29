<?php

namespace App\Services\DirectorVoice;

class OfferSpeechText
{
    public function __construct(
        private readonly ?SerbianAmountSpeech $amounts = null,
    ) {}

    private function amounts(): SerbianAmountSpeech
    {
        return $this->amounts ?? new SerbianAmountSpeech;
    }

    public function forSpeech(string $text): string
    {
        $spoken = $this->flattenTables($text);
        $spoken = preg_replace('/!\[[^\]]*]\([^)]*\)/', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/\[([^\]]+)]\([^)]*\)/', '$1', $spoken) ?? $spoken;
        $spoken = preg_replace('/^#{1,6}\s*/m', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/(\*\*|__|`+)/u', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/^\s*\|?\s*-{3,}\s*\|.*$/m', '', $spoken) ?? $spoken;
        $spoken = str_replace(['€'], ' EUR ', $spoken);
        // EUR/RSD ostavi token uz broj da replaceAmounts uhvati valutu; posle se pretvori u „evra”
        $spoken = $this->dropEnglishOnlySentences($spoken);
        $spoken = $this->serbianizeEnglishLabels($spoken);
        $spoken = $this->amounts()->softenCompanyNamesInText($spoken);
        $spoken = $this->amounts()->replaceAmountsInText($spoken);
        // Preostali EUR/RSD bez broja (ako je ostao)
        $spoken = preg_replace('/\bEUR\b/u', 'evra', $spoken) ?? $spoken;
        $spoken = preg_replace('/\bRSD\b/u', 'dinara', $spoken) ?? $spoken;
        $spoken = preg_replace('/\bUSD\b/u', 'dolara', $spoken) ?? $spoken;
        $spoken = preg_replace('/[ \t]+/u', ' ', $spoken) ?? $spoken;
        $spoken = preg_replace("/\n{3,}/u", "\n\n", $spoken) ?? $spoken;

        return trim($spoken);
    }

    private function flattenTables(string $text): string
    {
        return preg_replace_callback(
            '/(?:^\|.+\|\s*$\n?)+/m',
            function (array $match): string {
                $rows = preg_split('/\n/', trim($match[0])) ?: [];
                $headers = [];
                $lines = [];
                foreach ($rows as $row) {
                    $cells = array_values(array_filter(array_map(
                        'trim',
                        explode('|', trim($row, "| \t"))
                    ), fn (string $cell) => $cell !== ''));
                    if ($cells === [] || $this->isSeparatorRow($cells)) {
                        continue;
                    }
                    if ($headers === []) {
                        $headers = $cells;
                        continue;
                    }
                    $parts = [];
                    foreach ($cells as $i => $cell) {
                        $label = $headers[$i] ?? '';
                        $parts[] = $label !== '' ? $label.': '.$cell : $cell;
                    }
                    if ($parts !== []) {
                        $lines[] = implode(', ', $parts).'.';
                    }
                }

                return $lines !== [] ? implode(' ', $lines)."\n" : '';
            },
            $text
        ) ?? $text;
    }

    private function serbianizeEnglishLabels(string $text): string
    {
        $map = [
            '/\bunit\s+price\b/iu' => 'jedinična cena',
            '/\bpayment\s+terms\b/iu' => 'uslovi plaćanja',
            '/\bdelivery\s+time\b/iu' => 'rok isporuke',
            '/\bvalid\s+until\b/iu' => 'važi do',
            '/\btotal\s+amount\b/iu' => 'ukupan iznos',
            '/\boffer\s+(?:no\.?|number)\b/iu' => 'broj ponude',
            '/\bquotation\b/iu' => 'ponuda',
            '/\binvoice\b/iu' => 'faktura',
            '/\bquantity\b/iu' => 'količina',
            '/\bdescription\b/iu' => 'opis',
            '/\bdelivery\b/iu' => 'isporuka',
            '/\bpayment\b/iu' => 'plaćanje',
            '/\bprice\b/iu' => 'cena',
            '/\btotal\b/iu' => 'ukupno',
            '/\bitem\b/iu' => 'stavka',
            '/\bcompany\b/iu' => 'firma',
            '/\bdate\b/iu' => 'datum',
            '/\bpages?\b/iu' => 'strana',
        ];
        foreach ($map as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    private function dropEnglishOnlySentences(string $text): string
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];
        $kept = [];
        foreach ($parts as $part) {
            if ($this->looksEnglishOnly($part)) {
                continue;
            }
            $kept[] = $part;
        }

        return trim(implode(' ', $kept));
    }

    private function looksEnglishOnly(string $sentence): bool
    {
        if (preg_match('/[čćžšđČĆŽŠĐа-яА-Я]/u', $sentence)) {
            return false;
        }
        // Kratak naziv firme / brand — zadrži (npr. Siemens AG, Cement Plus)
        $trimmed = trim($sentence, " \t.!");
        $wordCount = preg_match_all('/\b[\p{L}]{2,}\b/u', $trimmed);
        if ($wordCount > 0 && $wordCount <= 4
            && ! preg_match('/\b(please|attached|quotation|terms|conditions|sincerely|regards|thank)\b/iu', $trimmed)) {
            return false;
        }
        $englishHits = preg_match_all(
            '/\b(the|and|or|for|with|this|that|from|your|our|please|offer|quotation|invoice|terms|conditions|limited|amount|item|description|valid|until|please|thank|regards|sincerely)\b/iu',
            $sentence
        );
        $words = preg_match_all('/\b[\p{L}]{2,}\b/u', $sentence);

        return $englishHits >= 3 && $words > 0 && ($englishHits / $words) > 0.35;
    }

    /**
     * @param  list<string>  $cells
     */
    private function isSeparatorRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (! preg_match('/^:?-{3,}:?$/', $cell)) {
                return false;
            }
        }

        return $cells !== [];
    }
}
