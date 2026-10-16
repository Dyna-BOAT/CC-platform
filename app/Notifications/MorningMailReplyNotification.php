<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MorningMailReplyNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $gmailMessageId,
        private readonly string $from,
        private readonly string $subject,
        private readonly string $originalSubject,
        private readonly string $date,
        private readonly string $gmailUrl,
        private readonly string $kind,
        private readonly string $about,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $from = trim($this->from);
        if (mb_strlen($from) > 120) {
            $from = mb_substr($from, 0, 117).'…';
        }

        $title = $this->kind === 'komunikacija'
            ? 'Odgovor iz komunikacije'
            : 'Odgovor na upit';

        return [
            'type' => 'morning_mail_reply',
            'source' => $this->kind,
            'title' => $title,
            'message' => 'Stigao je odgovor na '.$this->about.' od '.$from
                .($this->date !== '' ? ' ('.$this->date.')' : '').'.',
            'url' => $this->gmailUrl,
            'href' => $this->gmailUrl,
            'action_label' => 'Otvori u inboxu',
            'gmail_message_id' => $this->gmailMessageId,
            'subject' => $this->subject,
            'original_subject' => $this->originalSubject,
            'about' => $this->about,
            'from' => $this->from,
        ];
    }
}
