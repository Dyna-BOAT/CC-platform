<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

class TenderDepartmentRoles
{
    /** Ista prava rukovodioca kao „Rukovodilac elektro instalacija na gradilištu”. */
    public const ELEKTRO_COORDINATOR_ROLES = [
        'Koordinator radova za elektro',
    ];

    public static function normalize(string $name): string
    {
        $map = [
            'š' => 's', 'Š' => 's',
            'đ' => 'dj', 'Đ' => 'dj',
            'č' => 'c', 'Č' => 'c',
            'ć' => 'c', 'Ć' => 'c',
            'ž' => 'z', 'Ž' => 'z',
        ];

        return mb_strtolower(strtr(trim($name), $map));
    }

    public static function isRukovodilac(?User $user): bool
    {
        return self::matches($user, fn (string $name) => str_starts_with($name, 'rukovodilac') || self::isElektroCoordinatorName($name));
    }

    public static function isDirector(?User $user): bool
    {
        return self::matches($user, fn (string $name) => str_contains($name, 'direktor'));
    }

    public static function isDepartmentHead(?User $user): bool
    {
        return self::isRukovodilac($user) || self::isDirector($user);
    }

    public static function isReferentOrKoordinator(?User $user): bool
    {
        return self::matches($user, fn (string $name) => str_contains($name, 'referent') || str_contains($name, 'koordinator'));
    }

    /**
     * Aktivni rukovodioci.
     *
     * @return Collection<int, User>
     */
    public static function rukovodioci(): Collection
    {
        return self::usersWithRoles(fn (string $name) => str_starts_with($name, 'rukovodilac') || self::isElektroCoordinatorName($name));
    }

    /**
     * Aktivni rukovodioci i direktori.
     *
     * @return Collection<int, User>
     */
    public static function departmentHeads(): Collection
    {
        return self::usersWithRoles(fn (string $name) => str_starts_with($name, 'rukovodilac') || str_contains($name, 'direktor') || self::isElektroCoordinatorName($name));
    }

    private static function isElektroCoordinatorName(string $normalizedName): bool
    {
        foreach (self::ELEKTRO_COORDINATOR_ROLES as $role) {
            if ($normalizedName === self::normalize($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  callable(string): bool  $predicate
     * @return Collection<int, User>
     */
    private static function usersWithRoles(callable $predicate): Collection
    {
        $roleIds = Role::query()
            ->get(['id', 'name'])
            ->filter(fn (Role $role) => $predicate(self::normalize((string) $role->name)))
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->active()
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $roleIds))
            ->get()
            ->unique('id')
            ->values();
    }

    private static function matches(?User $user, callable $predicate): bool
    {
        if (! $user) {
            return false;
        }

        foreach ($user->getRoleNames() as $name) {
            if ($predicate(self::normalize((string) $name))) {
                return true;
            }
        }

        return false;
    }
}
