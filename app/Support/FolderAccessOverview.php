<?php

namespace App\Support;

use App\Models\FolderRole;
use Illuminate\Support\Collection;

class FolderAccessOverview
{
    /**
     * Tekstualni pregled svih foldera i uloga (panel + config) za polje Napomena.
     */
    public static function buildNotes(
        array $folderPaths,
        Collection $folderRolesByPath,
        array $configRulesByPath
    ): string {
        $lines = [];
        $lines[] = 'PREGLED DOZVOLA PO FOLDERIMA (globalno — svi projekti)';
        $lines[] = 'Generisano: ' . now()->format('d.m.Y H:i');
        $lines[] = '';
        $lines[] = 'Uloge sa punim pristupom SVIM folderima (bez obzira na listu ispod):';
        $lines[] = '  ' . implode(', ', FolderConfigAccessResolver::FULL_ACCESS_ROLES);
        $lines[] = '';
        $lines[] = 'Legenda: [Panel] = baza (menja se na ovom panelu); [Config] = access-rules.php (menja se u kodu).';
        $lines[] = 'Dodela na roditeljskom folderu u panelu važi i za sve podfoldere.';
        $lines[] = str_repeat('—', 72);

        foreach ($folderPaths as $path) {
            $path = trim((string) $path, '/');
            if ($path === '') {
                continue;
            }

            $lines[] = '';
            $lines[] = $path;

            $panelParts = self::panelLinesForPath($path, $folderRolesByPath);
            $configParts = self::configLinesForPath($configRulesByPath[$path] ?? []);

            if ($panelParts === []) {
                $lines[] = '  [Panel] —';
            } else {
                foreach ($panelParts as $line) {
                    $lines[] = '  [Panel] ' . $line;
                }
            }

            if ($configParts === []) {
                $lines[] = '  [Config] —';
            } else {
                foreach ($configParts as $line) {
                    $lines[] = '  [Config] ' . $line;
                }
            }

            if ($panelParts === [] && $configParts === []) {
                $lines[] = '  → Samo korisnici sa punim pristupom (gore).';
            }
        }

        $lines[] = '';
        $lines[] = str_repeat('—', 72);
        $lines[] = 'Ukupno foldera u strukturi: ' . count(array_filter($folderPaths, fn ($p) => trim((string) $p, '/') !== ''));

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    private static function panelLinesForPath(string $path, Collection $folderRolesByPath): array
    {
        $pathKeys = self::pathLookupKeys($path);
        $seen = [];
        $lines = [];

        foreach ($pathKeys as $key) {
            /** @var Collection<int, FolderRole> $rows */
            $rows = $folderRolesByPath->get($key, collect());
            foreach ($rows as $fr) {
                $label = null;
                if ($fr->role_group) {
                    $label = 'grupa «' . $fr->role_group . '»';
                    if ($key !== $path) {
                        $label .= ' (na putanji «' . $key . '»)';
                    }
                } elseif ($fr->role) {
                    $label = 'uloga «' . $fr->role->name . '»';
                    if ($key !== $path) {
                        $label .= ' (na putanji «' . $key . '»)';
                    }
                }
                if ($label === null || isset($seen[$label])) {
                    continue;
                }
                $seen[$label] = true;
                $lines[] = $label;
            }
        }

        sort($lines);

        return $lines;
    }

    /**
     * @param  array<int, array{group: string, roles: array<int, string>, matched_via: string}>  $configRules
     * @return array<int, string>
     */
    private static function configLinesForPath(array $configRules): array
    {
        $lines = [];
        foreach ($configRules as $cfg) {
            $via = ($cfg['matched_via'] ?? '') !== '' ? ' (uparivanje: ' . $cfg['matched_via'] . ')' : '';
            $lines[] = 'grupa «' . $cfg['group'] . '»: ' . implode(', ', $cfg['roles']) . $via;
        }
        sort($lines);

        return $lines;
    }

    /** @return array<int, string> */
    private static function pathLookupKeys(string $folderPath): array
    {
        $folderPath = trim($folderPath, '/');
        $keys = [$folderPath, basename($folderPath)];
        $prefix = '';
        foreach (explode('/', $folderPath) as $segment) {
            $prefix = $prefix === '' ? $segment : $prefix . '/' . $segment;
            $keys[] = $prefix;
        }

        return array_values(array_unique($keys));
    }
}
