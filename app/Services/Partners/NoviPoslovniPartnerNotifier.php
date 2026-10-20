<?php

namespace App\Services\Partners;

use App\Models\PoslovniPartner;
use App\Models\User;
use App\Notifications\NoviPoslovniPartnerNotification;
use App\Support\NotificationSubscriptions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

class NoviPoslovniPartnerNotifier
{
    public const ROLE = 'Administrator kooperanta';

    public function notify(PoslovniPartner $partner): void
    {
        try {
            $roleNames = Role::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(self::ROLE)])
                ->pluck('name')
                ->all();
            if ($roleNames === []) {
                return;
            }

            $actorId = (int) (Auth::id() ?? 0);
            $createdBy = trim((string) (Auth::user()?->name ?? ''));
            $recipients = User::role($roleNames)->get()
                ->reject(fn (User $user) => $actorId > 0 && (int) $user->id === $actorId)
                ->unique('id')
                ->values();
            $recipients = NotificationSubscriptions::filterUsers(
                $recipients,
                NoviPoslovniPartnerNotification::class
            );
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send(
                $recipients,
                NoviPoslovniPartnerNotification::forPartner(
                    $partner,
                    $createdBy !== '' ? $createdBy : null
                )
            );
        } catch (\Throwable $e) {
            Log::warning('Obaveštenje o novom poslovnom partneru nije poslato.', [
                'poslovni_partner_id' => $partner->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
