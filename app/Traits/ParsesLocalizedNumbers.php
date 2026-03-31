<?php

namespace App\Traits;

trait ParsesLocalizedNumbers
{
    /**
     * Parse localized numeric string like "2.275.596,78" to float/string for DB.
     * Returns null for empty values.
     */
    protected function parseLocalizedNumber($value)
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) && is_numeric($value)) return (float)$value;

        $v = trim($value);
        // Remove non-breaking spaces
        $v = str_replace("\xc2\xa0", ' ', $v);
        // Remove thousands separators (dot or space)
        $v = str_replace(['.', ' '], '', $v);
        // Replace decimal comma with dot
        $v = str_replace(',', '.', $v);

        // If still contains non-numeric characters, strip anything except digits, dot and minus
        $v = preg_replace('/[^0-9.\-]/', '', $v);

        return $v === '' ? null : (float)$v;
    }
}
