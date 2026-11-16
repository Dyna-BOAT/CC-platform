<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TenderVarijantaPoslataNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenderId,
        private readonly string $tenderName,
        private readonly string $variantLabel,
        private readonly string $recipientEmail,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $url = route('tender-ponuda', $this->tenderId);
        $to = trim($this->recipientEmail);

        return [
            'type' => 'tender_varijanta_poslata',
            'title' => 'Poslata varijanta tenderske ponude',
            'message' => 'Poslata je '.$this->variantLabel.' tenderske ponude za tender „'.$this->tenderName.'”'
                .($to !== '' ? ' na '.$to : '')
                .'.',
            'url' => $url,
            'href' => $url,
            'action_label' => 'Otvori tenderske ponude',
            'tender_id' => $this->tenderId,
        ];
    }
}
