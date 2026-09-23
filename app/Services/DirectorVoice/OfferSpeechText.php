<?php

namespace App\Services\DirectorVoice;

class OfferSpeechText
{
    public function forSpeech(string $text): string
    {
        $spoken = $this->flattenTables($text);
        $spoken = preg_replace('/!\[[^\]]*]\([^)]*\)/', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/\[([^\]]+)]\([^)]*\)/', '$1', $spoken) ?? $spoken;
        $spoken = preg_replace('/^#{1,6}\s*/m', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/(\*\*|__|`+)/u', '', $spoken) ?? $spoken;
        $spoken = preg_replace('/^\s*\|?\s*-{3,}\s*\|.*$/m', '', $spoken) ?? $spoken;
        $spoken = str_replace(['€', 'EUR'], ' evra ', $spoken);
        $spoken = preg_replace('/\bRSD\b/u', ' dinara ', $spoken) ?? $spoken;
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
