<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class UpitiPoslatiNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly string $partnerName,
        private readonly ?string $projectName,
        private readonly int $listaPonudaId,
        private readonly ?int $tenderId,
        private readonly int $emailsSentCount = 1,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $message = 'Kooperant: '.$this->partnerName;
        if ($this->projectName) {
            $message .= ' · Projekat: '.$this->projectName;
        }
        $count = max(1, $this->emailsSentCount);
        $message .= $count === 1
            ? ' · Upit je poslat kooperantu.'
            : ' · Poslato je '.$count.' email upita kooperantima.';

        return [
            'type' => 'upiti_poslati',
            'title' => 'Poslati upiti za ponudu',
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori listu upita',
            'lista_ponuda_id' => $this->listaPonudaId,
            'tender_id' => $this->tenderId,
        ];
    }
}
