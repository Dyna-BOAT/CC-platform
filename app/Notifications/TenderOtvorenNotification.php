<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TenderOtvorenNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenderId,
        private readonly string $tenderName,
        private readonly string $openedBy,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $url = route('tenders.index', ['tim' => $this->tenderId]);
        $who = trim($this->openedBy);

        return [
            'type' => 'tender_otvoren',
            'title' => 'Otvoren tender',
            'message' => 'Tender „'.$this->tenderName.'” je otvoren'
                .($who !== '' ? ' ('.$who.')' : '')
                .'. Dodajte članove iz svog odeljenja.',
            'url' => $url,
            'href' => $url,
            'action_label' => 'Dodaj članove tima',
            'tender_id' => $this->tenderId,
        ];
    }
}
