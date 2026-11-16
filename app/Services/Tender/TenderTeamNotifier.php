<?php

namespace App\Services\Tender;

use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderOtvorenNotification;
use App\Notifications\TenderStatusPromenaNotification;
use App\Notifications\TenderTimDodatNotification;
use App\Notifications\TenderVarijantaPoslataNotification;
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
                ->whereIn('id', $ids)
                ->get()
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

    /**
     * Kreator iz Istraživanja i razvoja dobija poruku kad neko drugi promeni status tendera.
     */
    public function statusChanged(Tender $tender, string $oldStatus, string $newStatus, ?User $actor): void
    {
        $creatorId = (int) ($tender->created_by ?? 0);
        if ($creatorId <= 0 || $oldStatus === $newStatus) {
            return;
        }
        if ($actor && (int) $actor->id === $creatorId) {
            return;
        }

        try {
            $creator = $this->researchCreator($tender);
            if (! $creator) {
                return;
            }

            $recipients = NotificationSubscriptions::filterUsers(
                collect([$creator]),
                TenderStatusPromenaNotification::class
            );
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new TenderStatusPromenaNotification(
                tenderId: (int) $tender->id,
                tenderName: (string) $tender->name,
                oldStatus: $oldStatus,
                newStatus: $newStatus,
            ));
        } catch (\Throwable $e) {
            Log::warning('Obaveštenje o promeni statusa tendera nije poslato.', [
                'tender_id' => $tender->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Isti kreator dobija poruku kad je varijanta tenderske ponude poslata mejlom.
     */
    public function variantSent(Tender $tender, string $variantLabel, string $recipientEmail): void
    {
        try {
            $creator = $this->researchCreator($tender);
            if (! $creator) {
                return;
            }

            $recipients = NotificationSubscriptions::filterUsers(
                collect([$creator]),
                TenderVarijantaPoslataNotification::class
            );
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new TenderVarijantaPoslataNotification(
                tenderId: (int) $tender->id,
                tenderName: (string) $tender->name,
                variantLabel: $variantLabel,
                recipientEmail: $recipientEmail,
            ));
        } catch (\Throwable $e) {
            Log::warning('Obaveštenje o poslatoj varijanti tenderske ponude nije poslato.', [
                'tender_id' => $tender->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function researchCreator(Tender $tender): ?User
    {
        $creatorId = (int) ($tender->created_by ?? 0);
        if ($creatorId <= 0) {
            return null;
        }

        $creator = User::query()->active()->find($creatorId);
        if (! $creator || ! $creator->hasAnyRole(['Istraživanje i razvoj', 'Istrazivanje i razvoj'])) {
            return null;
        }

        return $creator;
    }
}
