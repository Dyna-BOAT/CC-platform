<?php

namespace App\Notifications;

use App\Models\MeetingZapisnik;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ZapisnikSastankaNotification extends Notification
{
    use Queueable;

    public function __construct(
        public MeetingZapisnik $zapisnik,
        public string $senderName,
        public string $viewUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $title = $this->zapisnik->title ?: 'Zapisnik sastanka';
        $url = $this->zapisnik->exists
            ? route('meeting.zapisnik.document', $this->zapisnik)
            : url('/');
        $date = $this->zapisnik->meeting_date?->format('d.m.Y');
        $project = $this->zapisnik->project?->name;

        $message = $date ? "Datum: {$date}." : '';
        if ($project) {
            $message .= ($message !== '' ? ' ' : '')."Projekat: {$project}.";
        }
        $message .= ' Poslao: '.$this->senderName.'.';

        return [
            'type' => 'zapisnik_sastanka',
            'title' => 'Zapisnik sastanka — '.$title,
            'message' => trim($message),
            'url' => $url,
            'action_label' => 'Otvori dokument',
            'zapisnik_id' => $this->zapisnik->id,
            'project_id' => $this->zapisnik->project_id,
        ];
    }
}
