<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InvestitorOdgovorioNaUpitNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly string $partnerName,
        private readonly ?string $projectName,
        private readonly string $odluka,
        private readonly ?string $komentar,
        private readonly int $listaPonudaId,
        private readonly ?int $tenderId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $odlukaLabel = $this->odluka === 'saglasnost' ? 'Saglasnost' : 'Komentar';
        $message = 'Kooperant: '.$this->partnerName;
        if ($this->projectName) {
            $message .= ' · Projekat: '.$this->projectName;
        }
        $message .= ' · Investitor: '.$odlukaLabel.'.';
        $note = trim((string) $this->komentar);
        if ($note !== '') {
            if (mb_strlen($note) > 280) {
                $note = mb_substr($note, 0, 277).'…';
            }
            $message .= ' '.$note;
        }

        return [
            'type' => 'investitor_odgovorio_na_upit',
            'title' => 'Investitor: '.$odlukaLabel,
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori zahtev na listi',
            'lista_ponuda_id' => $this->listaPonudaId,
            'tender_id' => $this->tenderId,
        ];
    }
}
