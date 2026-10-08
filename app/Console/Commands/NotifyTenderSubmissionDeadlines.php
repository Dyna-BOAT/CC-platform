<?php

namespace App\Console\Commands;

use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderSubmissionDeadlineNotification;
use App\Support\NotificationSubscriptions;
use App\Support\TenderSektori;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class NotifyTenderSubmissionDeadlines extends Command
{
    protected $signature = 'notify:tender-submission-deadlines';

    protected $description = 'Svaki dan u narednih 7 dana do roka predaje: obaveštenje RSP TP i članovima tenderskog tima';

    public function handle(): int
    {
        $today = Carbon::today();
        Log::info('🔔 Pokreće se provera rokova predaje tendera...');

        $tenders = Tender::query()
            ->whereNotNull('rok_za_predaju')
            ->whereIn('status', ['Aktivan', 'Zamrznut'])
            ->with(['teamMembers' => function ($q) {
                $q->where('inactive', false);
            }])
            ->get();

        if ($tenders->isEmpty()) {
            Log::info('Nema aktivnih/zamrznutih tendera sa rokom predaje.');
            $this->info('Nema tendera za proveru.');

            return self::SUCCESS;
        }

        $rspUsers = User::role(TenderSektori::RSP_TP_ROLE_NAMES)->get();
        if ($rspUsers->isEmpty()) {
            Log::warning('⚠️ Nema korisnika sa ulogom Rukovodilac službe tehnicke pripreme.');
        }

        $sent = 0;

        foreach ($tenders as $tender) {
            $rok = Carbon::parse($tender->rok_za_predaju)->startOfDay();
            $daysLeft = (int) round($today->copy()->startOfDay()->diffInDays($rok, false));

            Log::info("📅 Tender #{$tender->id} „{$tender->name}“ — preostalo dana: {$daysLeft}");

            // Dan roka i svih 7 dana pre njega (0..7).
            if ($daysLeft < 0 || $daysLeft > 7) {
                continue;
            }

            $recipients = $this->recipientsForTender($tender, $rspUsers);
            if ($recipients->isEmpty()) {
                Log::warning("⚠️ Nema primalaca (RSP TP / tenderski tim) za tender #{$tender->id}.");
                continue;
            }

            foreach ($recipients as $user) {
                if (! NotificationSubscriptions::shouldSendTo($user, TenderSubmissionDeadlineNotification::class)) {
                    continue;
                }

                $user->notify(new TenderSubmissionDeadlineNotification($tender));
                $sent++;
                Log::info("✅ Poslata notifikacija: {$user->email} (tender #{$tender->id}, preostalo {$daysLeft} dana)");
            }
        }

        Log::info("✅ Provera rokova predaje tendera završena. Poslato: {$sent}");
        $this->info("Provera završena. Poslato: {$sent}");

        return self::SUCCESS;
    }

    /**
     * RSP TP (po sektoru) + aktivni članovi tenderskog tima, bez duplikata.
     *
     * @param  Collection<int, User>  $rspUsers
     * @return Collection<int, User>
     */
    private function recipientsForTender(Tender $tender, Collection $rspUsers): Collection
    {
        $tenderSektori = TenderSektori::listForTender($tender);
        $rsp = $tenderSektori === []
            ? $rspUsers
            : $rspUsers->filter(
                fn (User $user) => TenderSektori::tenderMatchesUserSektor($tender, $user->sektor)
            );

        $byId = $rsp->keyBy(fn (User $user) => (int) $user->id);

        $userIds = [];
        $emails = [];
        foreach ($tender->teamMembers as $member) {
            if ((int) ($member->user_id ?? 0) > 0) {
                $userIds[] = (int) $member->user_id;
            }
            $email = mb_strtolower(trim((string) ($member->email ?? '')));
            if ($email !== '') {
                $emails[] = $email;
            }
        }
        $userIds = array_values(array_unique($userIds));
        $emails = array_values(array_unique($emails));

        if ($userIds === [] && $emails === []) {
            return $byId->values();
        }

        $teamUsers = User::query()
            ->where(function ($q) use ($userIds, $emails) {
                if ($userIds !== []) {
                    $q->whereIn('id', $userIds);
                }
                foreach ($emails as $i => $email) {
                    if ($userIds === [] && $i === 0) {
                        $q->whereRaw('LOWER(email) = ?', [$email]);
                    } else {
                        $q->orWhereRaw('LOWER(email) = ?', [$email]);
                    }
                }
            })
            ->get();

        foreach ($teamUsers as $user) {
            $byId[(int) $user->id] = $user;
        }

        return $byId->values();
    }
}
