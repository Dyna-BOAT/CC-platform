<?php

namespace App\Support;

class EmailNotificationTypes
{
    public const ZAPISNIK_SASTANKA = 'zapisnik_sastanka';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::ZAPISNIK_SASTANKA => 'Zapisnik sastanka',
        ];
    }

    public static function label(string $type): string
    {
        return self::labels()[$type] ?? $type;
    }
}
