<?php

namespace App\Support;

use App\Models\User;

/**
 * Per-user dozvola za kreiranje tendera i upravljanje tenderskim procesom
 * (config allowlist e-mailova — bez cele Spatie uloge).
 */
class TenderProcessAccess
{
    public static function canManageProcess(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $email = mb_strtolower(trim((string) $user->email));
        if ($email === '') {
            return false;
        }

        $allowed = array_map(
            static fn ($e) => mb_strtolower(trim((string) $e)),
            (array) config('tender_access.process_manager_emails', [])
        );

        return in_array($email, $allowed, true);
    }
}
