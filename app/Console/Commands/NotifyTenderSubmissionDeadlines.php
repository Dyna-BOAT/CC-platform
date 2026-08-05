<?php

namespace App\Console\Commands;

use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderSubmissionDeadlineNotification;
use App\Support\NotificationSubscriptions;
use App\Support\TenderSektori;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class NotifyTenderSubmissionDeadlines extends Command
{
    protected $signature = 'notify:tender-submission-deadlines';

    protected $description = 'Obaveštenje RSP TP o roku za predaju tendera (rok_za_predaju) u narednih 7 dana';

    public function handle(): int
    {
        $today = Carbon::today();
        Log::info('🔔 Pokreće se provera rokova predaje tendera...');

        $tenders = Tender::query()
            ->whereNotNull('rok_za_predaju')
            ->whereIn('status', ['Aktivan', 'Zamrznut'])
            ->get();

        if ($tenders->isEmpty()) {
            Log::info('Nema aktivnih/zamrznutih tendera sa rokom predaje.');
            $this->info('Nema tendera za proveru.');

            return self::SUCCESS;
        }

        $rspUsers = User::role(TenderSektori::RSP_TP_ROLE_NAMES)->get();
        if ($rspUsers->isEmpty()) {
            Log::warning('⚠️ Nema korisnika sa ulogom Rukovodilac službe tehnicke pripreme.');
            $this->warn('Nema RSP TP korisnika.');

            return self::SUCCESS;
        }

        $sent = 0;

        foreach ($tenders as $tender) {
            $rok = Carbon::parse($tender->rok_za_predaju)->startOfDay();
            $daysLeft = $today->diffInDays($rok, false);

            Log::info("📅 Tender #{$tender->id} „{$tender->name}“ — preostalo dana: {$daysLeft}");

            if ($daysLeft < 0 || $daysLeft >= 7) {
                continue;
            }

            $tenderSektori = TenderSektori::listForTender($tender);
            $recipients = $tenderSektori === []
                ? $rspUsers
                : $rspUsers->filter(
                    fn (User $user) => TenderSektori::tenderMatchesUserSektor($tender, $user->sektor)
                );

            if ($recipients->isEmpty()) {
                Log::warning("⚠️ Nema RSP TP za sektor tendera #{$tender->id} (sektori: ".implode(', ', $tenderSektori).').');
                continue;
            }

            foreach ($recipients as $user) {
                if (! NotificationSubscriptions::shouldSendTo($user, TenderSubmissionDeadlineNotification::class)) {
                    continue;
                }

                $user->notify(new TenderSubmissionDeadlineNotification($tender));
                $sent++;
                Log::info("✅ Poslata notifikacija RSP TP: {$user->email} (tender #{$tender->id})");
            }
        }

        Log::info("✅ Provera rokova predaje tendera završena. Poslato: {$sent}");
        $this->info("Provera završena. Poslato: {$sent}");

        return self::SUCCESS;
    }
}
