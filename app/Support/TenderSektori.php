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

    /** Stari naziv Gradjevina i zapisi bez kvačica postaju kanonski sektor. */
    public static function canonical(?string $sektor): string
    {
        $raw = trim((string) $sektor);
        if ($raw === '' || in_array($raw, Tender::SEKTORI, true)) {
            return $raw;
        }

        return match (self::normalize($raw)) {
            'gradjevina', 'izvodjenje' => 'Izvođenje',
            'opsti', 'pravni', 'opsti i pravni' => 'Opšti i pravni',
            default => $raw,
        };
    }

    /**
     * @return list<string>
     */
    public static function legacyLabels(string $canonical): array
    {
        return match ($canonical) {
            'Izvođenje' => ['Gradjevina', 'Građevina', 'Izvodjenje'],
            'Opšti i pravni' => ['Opšti', 'Opsti', 'Pravni', 'Opsti i pravni', 'Opšti i Pravni'],
            default => [],
        };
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
            $item = self::canonical($item);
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
        $userNorm = self::normalize(self::canonical($userSektor));
        if ($userNorm === '') {
            return false;
        }
        foreach (self::listForTender($tender) as $ts) {
            if (self::normalize(self::canonical($ts)) === $userNorm) {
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
        $canonical = self::canonical($userSektor);
        if (! self::isConcreteUserSektor($canonical)) {
            return;
        }
        $userNorm = self::normalize($canonical);
        $labels = array_values(array_unique(array_merge(
            array_values(array_filter(
                Tender::SEKTORI,
                fn (string $label) => self::normalize($label) === $userNorm
            )),
            self::legacyLabels($canonical)
        )));
        $matchNorms = array_values(array_unique(array_merge(
            [$userNorm],
            array_map(fn (string $label) => self::normalize($label), self::legacyLabels($canonical))
        )));
        $hasSektoriColumn = Schema::hasColumn((new Tender)->getTable(), 'sektori');

        $query->where(function ($q) use ($labels, $matchNorms, $hasSektoriColumn) {
            foreach ($labels as $label) {
                $q->orWhere('sektor', $label);
            }
            foreach ($matchNorms as $norm) {
                $q->orWhereRaw('LOWER(TRIM(COALESCE(sektor, ""))) = ?', [$norm]);
            }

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
        return self::sanitizeList([self::canonical($user->sektor ?? '')]);
    }

    /** Dodeljen sektor na korisniku (uključujući Tehničku pripremu) — obavezan za RSP TP. */
    public static function isConcreteUserSektor(?string $sektor): bool
    {
        $sektor = self::canonical($sektor);

        return $sektor !== '' && in_array($sektor, Tender::SEKTORI, true);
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

    /** @return list<string> */
    public static function concreteSektoriForUserAssignment(): array
    {
        return Tender::SEKTORI;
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
