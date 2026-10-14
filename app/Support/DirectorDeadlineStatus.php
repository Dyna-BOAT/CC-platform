<?php

namespace App\Support;

class DirectorDeadlineStatus
{
    public const SOON_DAYS = 7;

    public static function tone(int $days): string
    {
        if ($days < 0) {
            return 'kasni';
        }
        if ($days <= self::SOON_DAYS) {
            return 'istice';
        }

        return 'planiran';
    }

    public static function title(int $days, bool $milestone): string
    {
        if ($days < 0) {
            return 'Rok je istekao';
        }
        if ($days === 0) {
            return 'Rok ističe danas';
        }
        if ($days <= self::SOON_DAYS) {
            return 'Rok ističe za '.$days.' '.($days === 1 ? 'dan' : 'dana');
        }
        if ($milestone) {
            return 'Milestone planiran';
        }

        return 'Rok planiran';
    }
}
