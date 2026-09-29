<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OdgovorNaUpitZaObraduNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly string $partnerName,
        private readonly ?string $projectName,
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
        $message .= ' · Odgovor na upit je prosleđen na obradu.';

        return [
            'type' => 'odgovor_na_upit_za_obradu',
            'title' => 'Odgovor na upit — prosleđeno na obradu',
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori odgovor na listi',
            'lista_ponuda_id' => $this->listaPonudaId,
            'tender_id' => $this->tenderId,
        ];
    }
}
