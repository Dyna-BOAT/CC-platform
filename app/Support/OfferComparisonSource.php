<?php

namespace App\Support;

use App\Models\OfferComparisonSetting;
use Illuminate\Support\Facades\Schema;

/** Odakle nova analiza uzima predmer: tenderska dokumentacija ili samo fajl sa računara. */
class OfferComparisonSource
{
    public const DRIVE = 'drive';

    public const LOCAL = 'local';

    public static function localOnly(): bool
    {
        // Privremeno isključeno: lokalni izbor predmera usporava obradu/UX.
        // return self::mode() === self::LOCAL;
        return false;
    }

    public static function mode(): string
    {
        // Privremeno uvek Drive (tenderska dokumentacija).
        return self::DRIVE;

        // $stored = self::stored();
        // if ($stored !== null) {
        //     return $stored;
        // }
        //
        // return config('services.offer_comparison.local_only') ? self::LOCAL : self::DRIVE;
    }

    public static function save(string $mode): void
    {
        OfferComparisonSetting::put(
            'predmer_source',
            $mode === self::LOCAL ? self::LOCAL : self::DRIVE
        );
    }

    private static function stored(): ?string
    {
        if (! Schema::hasTable('offer_comparison_settings')) {
            return null;
        }

        $value = OfferComparisonSetting::getValue('predmer_source');

        return in_array($value, [self::DRIVE, self::LOCAL], true) ? $value : null;
    }
}
