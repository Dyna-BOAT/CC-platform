<?php

namespace App\Support;

use App\Models\User;

/**
 * Koje grupe/uloge iz config/access-rules.php važe za datu putanju foldera
 * (ista logika kao ProjectController::folderAllowedByAccessRules).
 */
class FolderConfigAccessResolver
{
    /** Uloge sa punim pristupom svim folderima (ne dolaze iz config liste po folderu). */
    public const FULL_ACCESS_ROLES = [
        'superadmin',
        'admin',
        'Koordinator projekta',
        'Direktor',
        'Izvršni direktor',
        'Operativni direktor',
        'Menadžer gradilišne dokumentacije',
        'Rukovodilac projektnog biroa',
    ];

    public static function userHasFullDocumentationAccess(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::FULL_ACCESS_ROLES);
    }

    /**
     * @return array<int, array{group: string, roles: array<int, string>, matched_via: string}>
     */
    public static function rulesForFolderPath(string $folderPath): array
    {
        $folderPath = trim($folderPath, '/');
        if ($folderPath === '') {
            return [];
        }

        $matches = [];

        foreach (config('access-rules.access_rules', []) as $groupName => $rule) {
            $matchedVia = null;
            foreach ($rule['folders'] ?? [] as $allowed) {
                if (self::folderMatchesAllowed($folderPath, (string) $allowed)) {
                    $matchedVia = trim((string) $allowed, '/');
                    break;
                }
            }

            if ($matchedVia === null) {
                continue;
            }

            $matches[] = [
                'group' => (string) $groupName,
                'roles' => array_values($rule['roles'] ?? []),
                'matched_via' => $matchedVia,
            ];
        }

        return $matches;
    }

    /**
     * @param  array<int, string>  $folderPaths
     * @return array<string, array<int, array{group: string, roles: array<int, string>, matched_via: string}>>
     */
    public static function mapForPaths(array $folderPaths): array
    {
        $out = [];
        foreach ($folderPaths as $path) {
            $path = trim((string) $path, '/');
            if ($path === '') {
                continue;
            }
            $rules = self::rulesForFolderPath($path);
            if ($rules !== []) {
                $out[$path] = $rules;
            }
        }

        return $out;
    }

    public static function folderMatchesAllowed(string $folderPath, string $allowed): bool
    {
        $folderPath = trim($folderPath, '/');
        $allowed = trim($allowed, '/');
        if ($allowed === '' || $folderPath === '') {
            return false;
        }

        $basename = basename($folderPath);

        if ($allowed === $folderPath
            || $allowed === $basename
            || str_ends_with($folderPath, '/' . $allowed)
            || str_starts_with($folderPath, $allowed . '/')) {
            return true;
        }

        // Nasleđivanje: ako je bilo koji roditelj u putanji dozvoljen (po punom path-u ili basename),
        // podfolderi (npr. 4. nivo kreiran u pickeru) ostaju otvoreni bez upisa u config.
        $prefix = '';
        foreach (explode('/', $folderPath) as $segment) {
            $prefix = $prefix === '' ? $segment : $prefix.'/'.$segment;
            if ($prefix === $folderPath) {
                break;
            }
            if ($allowed === $prefix
                || $allowed === $segment
                || str_ends_with($prefix, '/'.$allowed)
                || str_starts_with($prefix, $allowed.'/')) {
                return true;
            }
        }

        return false;
    }
}
