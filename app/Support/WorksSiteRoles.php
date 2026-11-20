<?php

namespace App\Support;

use App\Models\ListaPonuda;
use App\Models\TenderIzvodjenjeDokument;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** Rukovodilac radova i koordinator radova: isti pristup, bez cena ponuda i bez neoznačene tenderske dokumentacije. */
class WorksSiteRoles
{
    public static function matches(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        foreach ($user->getRoleNames() as $name) {
            $normalized = TenderDepartmentRoles::normalize((string) $name);
            if (str_contains($normalized, 'koordinator radova')) {
                return true;
            }
            if (str_starts_with($normalized, 'rukovodilac') && str_contains($normalized, 'radova')) {
                return true;
            }
        }

        return false;
    }

    /** Ponuda koju je ovaj korisnik poslao i koju sam obrađuje. */
    public static function seesOwnOfferDetails(?User $user, ?ListaPonuda $ponuda): bool
    {
        return $user !== null
            && $ponuda !== null
            && self::limitsOfferView($user)
            && (int) ($ponuda->user_id ?? 0) === (int) $user->id;
    }

    /** Bez komercijalne uloge: nema cena, a tenderska dokumentacija je samo označena za izvođenje. */
    public static function limitsOfferView(?User $user): bool
    {
        return self::matches($user)
            && ! TenderTeamAccess::hasCommercialRole($user)
            && ! TenderProcessAccess::canManageProcess($user);
    }

    /**
     * @return array{paths: array<string, true>, ids: array<string, true>}
     */
    public static function markedIndex(int $tenderId): array
    {
        $paths = [];
        $ids = [];
        if ($tenderId < 1 || ! Schema::hasTable('tender_izvodjenje_dokumenta')) {
            return ['paths' => $paths, 'ids' => $ids];
        }

        $rows = TenderIzvodjenjeDokument::query()
            ->where('tender_id', $tenderId)
            ->where(function ($query) {
                $query->where('za_izvodjenje', true)->orWhere('je_predmer', true);
            })
            ->get(['path', 'file_id']);

        foreach ($rows as $row) {
            $path = self::normalizePath((string) ($row->path ?? ''));
            if ($path !== '') {
                $paths[$path] = true;
            }
            $fileId = trim((string) ($row->file_id ?? ''));
            if ($fileId !== '') {
                $ids[$fileId] = true;
            }
        }

        return ['paths' => $paths, 'ids' => $ids];
    }

    /**
     * @param  array{paths: array<string, true>, ids: array<string, true>}  $index
     */
    public static function isMarked(?string $path, ?string $fileId, array $index): bool
    {
        $path = self::normalizePath((string) $path);
        $fileId = trim((string) $fileId);

        return ($path !== '' && isset($index['paths'][$path]))
            || ($fileId !== '' && isset($index['ids'][$fileId]));
    }

    private static function normalizePath(string $path): string
    {
        return trim(str_replace('\\', '/', $path), '/');
    }
}
