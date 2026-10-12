<?php

namespace App\Observers;

use App\Models\PonudaDokument;
use App\Notifications\NovaPonudaZaSaglasnostNotification;
use App\Support\IncomingPonudaDokumentNotify;
use App\Support\NotificationSubscriptions;
use App\Support\PonudaOdobravanjeAccess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class PonudaDokumentObserver
{
    public function created(PonudaDokument $document): void
    {
        if (! IncomingPonudaDokumentNotify::shouldNotify($document)) {
            return;
        }

        try {
            $recipients = PonudaOdobravanjeAccess::saglasnostNotifyUsers($document)
                ->reject(fn ($user) => (int) $user->id === (int) $document->user_id)
                ->values();
            $recipients = NotificationSubscriptions::filterUsers(
                $recipients,
                NovaPonudaZaSaglasnostNotification::class
            );

            if ($recipients->isNotEmpty()) {
                Notification::send(
                    $recipients,
                    NovaPonudaZaSaglasnostNotification::forDocument($document)
                );
            }
        } catch (\Throwable $e) {
            // Kreiranje ponude ne sme pasti samo zato što obaveštenje nije poslato.
            Log::warning('Slanje obaveštenja za novu ponudu nije uspelo.', [
                'ponuda_dokument_id' => $document->id,
                'tender_id' => $document->tender_id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
