<?php

namespace App\Console\Commands;

use App\Models\CommunicationPlan;
use App\Models\PlanUgovaranja;
use App\Models\User;
use App\Notifications\SubcontractorDeadlineNotification;
use App\Support\NotificationSubscriptions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class NotifySubcontractorDeadlines extends Command
{
    protected $signature = 'notify:subcontractor-deadlines';
    protected $description = 'Send notifications 7 days before subcontractor approval deadline';

    public function handle()
    {
        $today = Carbon::today();
        Log::info('🔔 Pokreće se provera podizvođača...');

        // Uzimamo planove koji još nisu ugovoreni
        $planItems = PlanUgovaranja::where('status', 'nije_ugovoreno')->get();

        if ($planItems->isEmpty()) {
            Log::info('Nema planova za proveru.');
            $this->info('Nema planova za proveru.');
            return;
        }

        foreach ($planItems as $item) {
            // Ako nema project_id — preskačemo
            if (empty($item->project_id)) {
                Log::warning("⚠️ PlanUgovaranja ID {$item->id} nema project_id, preskačem.");
                continue;
            }

            if (!$item->pocetak_ir || !$item->krajnji_datum_odobrenje_podizvodjaca) {
                Log::warning("⚠️ PlanUgovaranja ID {$item->id} nema definisan datum IR ili krajnji rok.");
                continue;
            }

            $daysLeft = $today->diffInDays($item->krajnji_datum_odobrenje_podizvodjaca, false);

            Log::info("📅 Provera plana #{$item->id} za projekat {$item->project_id} — preostalo dana: {$daysLeft}");

            if ($daysLeft < 7 && $daysLeft >= 0) {
                $commUsers = CommunicationPlan::where('project_id', $item->project_id)
                    ->whereIn('position', [
                        'Project Manager',
                        'Menadzer sektora tehnicke pripreme',
                        'Menadzer tehnicke pripreme',
                        'Menadzer sektora nabavke',
                        'koordinator',
                        'direktor'
                    ])
                    ->pluck('email');

                if ($commUsers->isEmpty()) {
                    Log::warning("⚠️ Nema korisnika u komunikacionom planu za projekat {$item->project_id}.");
                    continue;
                }

                Log::info("👥 Pronađeni korisnici: " . implode(', ', $commUsers->toArray()));

                foreach ($commUsers as $userEmail) {
                    $user = User::where('email', $userEmail)->first();

                    if ($user) {
                        if (!NotificationSubscriptions::shouldSendTo($user, SubcontractorDeadlineNotification::class)) {
                            continue;
                        }
                        $user->notify(new SubcontractorDeadlineNotification($item));
                        Log::info("✅ Poslata notifikacija korisniku: {$userEmail}");
                    } else {
                        Log::warning("⚠️ Korisnik sa emailom {$userEmail} nije pronađen u bazi.");
                    }
                }
            }
        }

        Log::info('✅ Provera završena.');
        $this->info('Provera završena.');
    }
}
