<?php

namespace App\Notifications;

use App\Models\Nalog;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NalogStatusIsporucenoNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Nalog $nalog,
        protected string $projectName,
        protected string $changedByName
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => 'Nalog isporučen: ' . ($this->nalog->nalog ?? ('#' . $this->nalog->id)),
            'message' => 'Gradilište: ' . $this->projectName . ' | Kategorija: ' . ($this->nalog->category ?? '-') . ' | Promenio status: ' . $this->changedByName,
            'url' => route('nabavke.nalozi'),
            'nalog_id' => $this->nalog->id,
            'project_id' => $this->nalog->project_id ?? $this->nalog->projekat ?? null,
            'status' => 'Isporuceno',
        ];
    }
}

