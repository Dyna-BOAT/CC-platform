<?php

namespace App\Traits;

use App\Support\LocalizedNumber;

trait ParsesLocalizedNumbers
{
    /**
     * Parse localized numeric string for DB (float).
     * US "8,680.00" and EU "8.680,00" → 8680.0
     */
    protected function parseLocalizedNumber($value)
    {
        return LocalizedNumber::parse($value);
    }
}
