<?php

namespace App\Services\DocumentAi;

/**
 * Iz Markdown-a izvuci pipe-tabele (| a | b |).
 */
final class MarkdownTableParser
{
    /**
     * @return list<array{cells: list<list<string>>, page: null}>
     */
    public static function parse(string $markdown): array
    {
        $markdown = trim($markdown);
        if ($markdown === '') {
            return [];
        }

        $lines = preg_split('/\R/u', $markdown) ?: [];
        $tables = [];
        $current = [];

        $flush = function () use (&$current, &$tables) {
            if (count($current) < 2) {
                $current = [];

                return;
            }
            $cells = [];
            foreach ($current as $i => $line) {
                if ($i === 1 && self::isSeparatorRow($line)) {
                    continue;
                }
                $row = self::splitRow($line);
                if ($row !== []) {
                    $cells[] = $row;
                }
            }
            if (count($cells) >= 2) {
                $tables[] = ['cells' => $cells, 'page' => null];
            }
            $current = [];
        };

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim !== '' && str_contains($trim, '|') && preg_match('/^\|?.+\|.+\|?$/u', $trim)) {
                $current[] = $trim;
            } else {
                $flush();
            }
        }
        $flush();

        return $tables;
    }

    private static function isSeparatorRow(string $line): bool
    {
        $line = trim($line, " \t|");

        return (bool) preg_match('/^[:\-\s|]+$/u', $line);
    }

    /**
     * @return list<string>
     */
    private static function splitRow(string $line): array
    {
        $line = trim($line);
        $line = trim($line, '|');
        $parts = array_map(
            static fn ($p) => trim((string) $p),
            explode('|', $line)
        );

        return array_values($parts);
    }
}
