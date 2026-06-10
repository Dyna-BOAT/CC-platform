<?php

namespace App\Support;

final class UlaznaFakturaUgovorRef
{
    public static function forUgovor(int $ugovorId): string
    {
        return 'u:' . $ugovorId;
    }

    public static function forAnex(int $anexId): string
    {
        return 'a:' . $anexId;
    }

    /**
     * @return array{type: 'u'|'a', id: int}|null
     */
    public static function parse(?string $ref): ?array
    {
        if ($ref === null || $ref === '') {
            return null;
        }

        if (!preg_match('/^(u|a):(\d+)$/', trim($ref), $m)) {
            return null;
        }

        return ['type' => $m[1], 'id' => (int) $m[2]];
    }
}
