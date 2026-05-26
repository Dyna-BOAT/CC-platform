<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class TenderSektori
{
    /** Rukovodilac službe tehničke pripreme — varijante naziva uloge u bazi. */
    public const RSP_TP_ROLE_NAMES = [
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme',
        'Rukovodilac sluzbe tehničke pripreme',
    ];

    public static function normalize(?string $s): string
    {
        $s = trim((string) $s);
        if ($s === '') {
            return '';
        }
        $map = [
            'š' => 's', 'Š' => 's',
            'đ' => 'dj', 'Đ' => 'dj',
            'č' => 'c', 'Č' => 'c',
            'ć' => 'c', 'Ć' => 'c',
            'ž' => 'z', 'Ž' => 'z',
        ];

        return mb_strtolower(strtr($s, $map));
    }

    /**
     * @param  array<int, string>|string|null  $input
     * @return list<string>
     */
    public static function sanitizeList(array|string|null $input): array
    {
        $items = is_array($input) ? $input : (is_string($input) ? [$input] : []);
        $allowed = array_fill_keys(Tender::SEKTORI, true);
        $out = [];
        foreach ($items as $item) {
            $item = trim((string) $item);
            if ($item !== '' && isset($allowed[$item])) {
                $out[] = $item;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @return list<string>
     */
    public static function listForTender(Tender $tender): array
    {
        $fromJson = $tender->sektori;
        if (is_string($fromJson)) {
            $decoded = json_decode($fromJson, true);
            $fromJson = is_array($decoded) ? $decoded : [];
        } elseif (! is_array($fromJson)) {
            $fromJson = [];
        }
        $list = self::sanitizeList($fromJson);
        if ($list === [] && ! empty($tender->sektor)) {
            $list = self::sanitizeList([$tender->sektor]);
        }

        return $list;
    }

    public static function tenderMatchesUserSektor(Tender $tender, ?string $userSektor): bool
    {
        $userNorm = self::normalize($userSektor);
        if ($userNorm === '') {
            return false;
        }
        foreach (self::listForTender($tender) as $ts) {
            if (self::normalize($ts) === $userNorm) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Tender>  $query
     */
    public static function scopeTenderMatchesUserSektor($query, ?string $userSektor): void
    {
        if (! self::isConcreteUserSektor($userSektor)) {
            return;
        }
        $userNorm = self::normalize($userSektor);
        $labels = array_values(array_filter(
            Tender::SEKTORI,
            fn (string $label) => self::normalize($label) === $userNorm
        ));
        $hasSektoriColumn = Schema::hasColumn((new Tender)->getTable(), 'sektori');

        $query->where(function ($q) use ($labels, $userNorm, $hasSektoriColumn) {
            foreach ($labels as $label) {
                $q->orWhere('sektor', $label);
            }
            $q->orWhereRaw('LOWER(TRIM(COALESCE(sektor, ""))) = ?', [$userNorm]);

            if ($hasSektoriColumn) {
                foreach ($labels as $label) {
                    $q->orWhereJsonContains('sektori', $label);
                    $q->orWhere('sektori', 'like', '%"'.$label.'"%');
                }
            }
        });
    }

    /**
     * Podrazumevani sektori pri unosu tendera (kreatorov dodeljeni sektor).
     *
     * @return list<string>
     */
    public static function defaultForCreator(?User $user): array
    {
        if (! $user) {
            return [];
        }
        $sektor = trim((string) ($user->sektor ?? ''));
        if ($sektor === '') {
            return [];
        }

        return self::sanitizeList([$sektor]);
    }

    /**
     * Konkretan sektor na korisniku (npr. Opremanje) — obavezan za RSP TP.
     */
    public static function isConcreteUserSektor(?string $sektor): bool
    {
        $sektor = trim((string) $sektor);
        if ($sektor === '' || ! in_array($sektor, Tender::SEKTORI, true)) {
            return false;
        }

        return ! self::isAllSectorsSektorLabel($sektor);
    }

    /** @param  list<string>  $roleNames */
    public static function rolesIncludeRspTp(array $roleNames): bool
    {
        return (bool) array_intersect($roleNames, self::RSP_TP_ROLE_NAMES);
    }

    public static function userIsRspTp(?User $user): bool
    {
        return $user && $user->hasAnyRole(self::RSP_TP_ROLE_NAMES);
    }

    /**
     * @return list<string>
     */
    public static function concreteSektoriForUserAssignment(): array
    {
        return array_values(array_filter(
            Tender::SEKTORI,
            fn (string $s) => ! self::isAllSectorsSektorLabel($s)
        ));
    }

    public static function userSeesAllSectors(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::isAllSectorsSektorLabel($user->sektor ?? null)
            || trim((string) ($user->sektor ?? '')) === '';
    }

    private static function isAllSectorsSektorLabel(?string $sektor): bool
    {
        $norm = self::normalize($sektor);

        return in_array($norm, ['tehnicka priprema', 'tehnicka', 'tp'], true);
    }

    public static function creatorMustPickSektori(?User $user): bool
    {
        if (! $user) {
            return true;
        }
        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        return self::defaultForCreator($user) === [];
    }
}
