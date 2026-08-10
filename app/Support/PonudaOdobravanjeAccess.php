<?php

namespace App\Support;

use App\Models\PonudaDokument;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Ko sme da čekira „Odobrena” na dokumentu ponude.
 */
class PonudaOdobravanjeAccess
{
    /**
     * @return list<string>
     */
    public static function approverRoles(): array
    {
        return [
            'admin',
            'superadmin',
            'Direktor',
            'Zamenik direktora',
            'Izvršni direktor',
            'Izvrsni direktor',
            'Finansijski direktor',
            'Referent tehnicke pripreme',
            'Referent tehničke pripreme',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac službe tehničke pripreme',
        ];
    }

    /**
     * Samo uloge koje stvarno postoje u bazi (Spatie baca grešku za nepostojeće).
     *
     * @return list<string>
     */
    public static function existingApproverRoles(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $cache = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', self::approverRoles())
            ->pluck('name')
            ->map(fn ($n) => (string) $n)
            ->values()
            ->all();

        return $cache;
    }

    public static function canApproveAny(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $roles = self::existingApproverRoles();
        if ($roles === []) {
            return false;
        }

        return $user->hasAnyRole($roles);
    }

    public static function canApproveDokument(?User $user, PonudaDokument $doc): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canApproveAny($user)) {
            return true;
        }

        // Referent / korisnik koji je postavio dokument ili listu ponude
        if ((int) ($doc->user_id ?? 0) === (int) $user->id) {
            return true;
        }

        $listaUserId = (int) ($doc->ponuda?->user_id ?? 0);
        if ($listaUserId > 0 && $listaUserId === (int) $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Korisnici koji mogu biti izabrani u popup-u „Ko odobrava ponudu”.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function selectableApprovers()
    {
        $roles = self::existingApproverRoles();
        if ($roles === []) {
            return collect();
        }

        return User::query()
            ->role($roles)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    public static function isSelectableApprover(?User $user): bool
    {
        return self::canApproveAny($user);
    }
}
