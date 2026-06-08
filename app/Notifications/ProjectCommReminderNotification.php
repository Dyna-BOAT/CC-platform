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
        $datePart = $this->reminderDate ? " Rok: {$this->reminderDate}." : '';
        $message = "Projekat: {$this->projectName}.{$datePart} Predmet: {$this->subject}";
        if ($who !== '') {
            $message .= " | Kome: {$who}";
        }
        $message .= ' Status nije potvrđen — proverite odgovor.';

        return [
            'project' => $this->projectName,
            'title' => "Podsetnik {$this->listLabel} — status nije potvrđen",
            'message' => $message,
            'url' => route('projects.communication.mail', $this->projectId),
            'list' => $this->listLabel,
            'message_id' => $this->messageId,
        ];
    }
}

