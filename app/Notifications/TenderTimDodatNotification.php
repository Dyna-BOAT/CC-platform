<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TenderTimDodatNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenderId,
        private readonly string $tenderName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $url = route('tenders.index', ['tim' => $this->tenderId, 'clan' => 1]);

        return [
            'type' => 'tender_tim_dodat',
            'title' => 'Dodati ste u tim tendera „'.$this->tenderName.'”',
            'message' => 'Dodati ste u tenderski tim tendera „'.$this->tenderName.'”.',
            'url' => $url,
            'href' => $url,
            'action_label' => 'Otvori tender',
            'tender_id' => $this->tenderId,
        ];
    }
}
