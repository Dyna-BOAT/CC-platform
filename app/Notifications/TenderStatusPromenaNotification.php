<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TenderStatusPromenaNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenderId,
        private readonly string $tenderName,
        private readonly string $oldStatus,
        private readonly string $newStatus,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $url = route('tenders.index');
        $from = $this->oldStatus !== '' ? $this->oldStatus : '—';
        $to = $this->newStatus !== '' ? $this->newStatus : '—';

        return [
            'type' => 'tender_status_promena',
            'title' => 'Promenjen status tendera',
            'message' => 'Tender „'.$this->tenderName.'” je promenio status: '.$from.' → '.$to.'.',
            'url' => $url,
            'href' => $url,
            'action_label' => 'Otvori listu tendera',
            'tender_id' => $this->tenderId,
        ];
    }
}
