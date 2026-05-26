<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\User;

class TenderSektori
{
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
        $fromJson = is_array($tender->sektori) ? $tender->sektori : [];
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

    public static function userSeesAllSectors(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $sektor = self::normalize($user->sektor ?? null);
        if ($sektor === '') {
            return true;
        }

        return in_array($sektor, ['tehnicka priprema', 'tehnicka', 'tp'], true);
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
