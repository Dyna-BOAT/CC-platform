<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ProjectCommReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public int $projectId,
        public string $projectName,
        public string $listLabel,
        public int $messageId,
        public string $subject,
        public ?string $toEmail = null,
        public ?string $toName = null,
        public ?string $reminderDate = null,
    ) {}

    public function via(object $notifiable): array
    {
        // Keep consistent with existing notifications (database only)
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $who = trim(($this->toName ?? '') . ($this->toEmail ? " ({$this->toEmail})" : ''));
        $datePart = $this->reminderDate ? " (rok: {$this->reminderDate})" : '';

        return [
            'project' => $this->projectName,
            'opis' => "Podsetnik ({$this->listLabel}): status nije potvrđen{$datePart}. Predmet: {$this->subject}" . ($who ? " | Kome: {$who}" : ''),
            'href' => "/projects/{$this->projectId}/komunikacija",
            'list' => $this->listLabel,
            'message_id' => $this->messageId,
        ];
    }
}

