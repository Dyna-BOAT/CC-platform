<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SaglasnostInvestitoraNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly string $partnerName,
        private readonly ?string $projectName,
        private readonly string $prilagodjenaPonuda,
        private readonly int $listaPonudaId,
        private readonly ?int $tenderId,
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
        $note = trim($this->prilagodjenaPonuda);
        if (mb_strlen($note) > 280) {
            $note = mb_substr($note, 0, 277).'…';
        }
        $message .= ' · Prilagođena ponuda čeka saglasnost. '.$note;

        return [
            'type' => 'saglasnost_investitora_upit',
            'title' => 'Ponuda čeka saglasnost investitora',
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori zahtev na listi',
            'lista_ponuda_id' => $this->listaPonudaId,
            'tender_id' => $this->tenderId,
        ];
    }
}
