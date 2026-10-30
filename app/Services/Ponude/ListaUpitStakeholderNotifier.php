<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\User;
use App\Notifications\UpitiPoslatiNotification;
use App\Support\ListaUpitStakeholderRecipients;
use App\Support\NotificationSubscriptions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class ListaUpitStakeholderNotifier
{
    public function notifyUpitiPoslati(ListaPonuda $lista, int $emailsSentCount = 1): int
    {
        $lista->loadMissing(['project', 'tender.project', 'poslovniPartner']);

        return $this->send(
            $lista,
            UpitiPoslatiNotification::class,
            new UpitiPoslatiNotification(
                url: $this->listaUrl($lista),
                partnerName: $this->partnerName($lista),
                projectName: $this->projectName($lista),
                listaPonudaId: (int) $lista->id,
                tenderId: $lista->tender_id ? (int) $lista->tender_id : null,
                emailsSentCount: $emailsSentCount,
            )
        );
    }

    private function send(ListaPonuda $lista, string $notificationClass, object $notification): int
    {
        $actorId = (int) (Auth::id() ?? 0);
        $recipients = NotificationSubscriptions::filterUsers(
            ListaUpitStakeholderRecipients::forLista($lista)
                ->reject(fn (User $user) => $actorId > 0 && (int) $user->id === $actorId)
                ->values(),
            $notificationClass
        );

        if ($recipients->isEmpty()) {
            return 0;
        }

        try {
            Notification::send($recipients, $notification);
        } catch (\Throwable $e) {
            Log::warning('Slanje obaveštenja stakeholderima upita nije uspelo.', [
                'lista_ponuda_id' => $lista->id,
                'notification' => $notificationClass,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }

        return $recipients->count();
    }

    private function listaUrl(ListaPonuda $lista): string
    {
        $tenderId = (int) ($lista->tender_id ?? 0);
        if ($tenderId <= 0) {
            return url('/');
        }

        try {
            return route('lista-upita-ponuda', [
                'tender' => $tenderId,
                'odgovor' => $lista->id,
            ]);
        } catch (\Throwable $e) {
            return url('/');
        }
    }

    private function partnerName(ListaPonuda $lista): string
    {
        return (string) (
            $lista->poslovniPartner?->naziv
            ?? $lista->naziv_ponudjaca
            ?? 'Kooperant'
        );
    }

    private function projectName(ListaPonuda $lista): ?string
    {
        $name = trim((string) (
            $lista->project?->name
            ?? $lista->tender?->project?->name
            ?? ''
        ));

        return $name !== '' ? $name : null;
    }
}
