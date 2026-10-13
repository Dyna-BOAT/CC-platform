<?php

namespace App\Services\Tender;

use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderOtvorenNotification;
use App\Notifications\TenderTimDodatNotification;
use App\Support\NotificationSubscriptions;
use App\Support\TenderDepartmentRoles;
use App\Support\TenderSektori;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class TenderTeamNotifier
{
    public function opened(Tender $tender, ?User $actor): void
    {
        if (! TenderDepartmentRoles::isRukovodilac($actor)) {
            return;
        }

        try {
            $recipients = TenderDepartmentRoles::rukovodioci()
                ->filter(fn (User $user) => TenderSektori::tenderMatchesUserSektor($tender, $user->sektor))
                ->reject(fn (User $user) => (int) $user->id === (int) $actor->id)
                ->values();
            $recipients = NotificationSubscriptions::filterUsers($recipients, TenderOtvorenNotification::class);
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new TenderOtvorenNotification(
                tenderId: (int) $tender->id,
                tenderName: (string) $tender->name,
                openedBy: (string) ($actor->name ?? ''),
            ));
        } catch (\Throwable $e) {
            Log::warning('Obaveštenje o otvorenom tenderu nije poslato.', [
                'tender_id' => $tender->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<int>  $userIds
     */
    public function membersAdded(Tender $tender, array $userIds, ?User $actor): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return;
        }

        try {
            $recipients = User::query()
                ->active()
                ->with('roles')
                ->whereIn('id', $ids)
                ->get()
                ->filter(fn (User $user) => TenderDepartmentRoles::isReferentOrKoordinator($user))
                ->reject(fn (User $user) => $actor && (int) $user->id === (int) $actor->id)
                ->unique('id')
                ->values();
            $recipients = NotificationSubscriptions::filterUsers($recipients, TenderTimDodatNotification::class);
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new TenderTimDodatNotification(
                tenderId: (int) $tender->id,
                tenderName: (string) $tender->name,
            ));
        } catch (\Throwable $e) {
            Log::warning('Obaveštenje o dodavanju u tim tendera nije poslato.', [
                'tender_id' => $tender->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
