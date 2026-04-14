<?php

namespace App\Support;

use App\Models\NotificationSubscription;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationSubscriptions
{
    /**
     * If there is at least one subscription row for a type, the type is considered "managed"
     * and only enabled users should receive it. If there are no rows, fall back to legacy behavior.
     */
    public static function isManagedType(string $notificationType): bool
    {
        return NotificationSubscription::query()
            ->where('notification_type', $notificationType)
            ->exists();
    }

    public static function shouldSendTo(User $user, string $notificationType): bool
    {
        if (!self::isManagedType($notificationType)) {
            return true; // legacy behavior: allow unless configured
        }

        return NotificationSubscription::query()
            ->where('user_id', $user->id)
            ->where('notification_type', $notificationType)
            ->where('enabled', true)
            ->exists();
    }

    /**
     * Filter a collection of users for a notification type using the managed/unmanaged rule.
     *
     * @param  \Illuminate\Support\Collection<int,User>  $users
     * @return \Illuminate\Support\Collection<int,User>
     */
    public static function filterUsers(Collection $users, string $notificationType): Collection
    {
        if (!self::isManagedType($notificationType)) {
            return $users;
        }

        $enabledIds = NotificationSubscription::query()
            ->where('notification_type', $notificationType)
            ->where('enabled', true)
            ->pluck('user_id')
            ->unique()
            ->all();

        $enabledMap = array_fill_keys($enabledIds, true);

        return $users->filter(fn (User $u) => isset($enabledMap[$u->id]))->values();
    }
}

