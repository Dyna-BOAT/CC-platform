<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ProjectCommManualEntryNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $listLabels
     */
    public function __construct(
        public int $projectId,
        public string $projectName,
        public string $subject,
        public string $enteredByName,
        public array $listLabels = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $lists = collect($this->listLabels)->filter()->unique()->values();
        $listsPart = $lists->isNotEmpty()
            ? ' Lista: '.$lists->implode(', ').'.'
            : '';

        return [
            'type' => 'project_comm_manual_entry',
            'project' => $this->projectName,
            'title' => 'Ručni unos u komunikaciju',
            'message' => "Projekat: {$this->projectName}. Predmet: {$this->subject}."
                .$listsPart
                ." Unos: {$this->enteredByName}.",
            'url' => route('projects.communication.mail', $this->projectId),
            'href' => route('projects.communication.mail', $this->projectId),
            'action_label' => 'Otvori komunikaciju',
            'subject' => $this->subject,
            'lists' => $lists->all(),
        ];
    }
}
