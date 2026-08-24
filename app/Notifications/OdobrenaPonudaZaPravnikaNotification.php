<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OdobrenaPonudaZaPravnikaNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $projectName,
        private readonly ?string $partnerName,
        private readonly string $filename,
        private readonly ?string $grupaLabel,
        private readonly string $url,
        private readonly ?int $projectId,
        private readonly int $documentId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $message = 'Odobrena je ponuda za projekat: '.$this->projectName;
        if ($this->partnerName) {
            $message .= ' · Ponudilac: '.$this->partnerName;
        }
        if ($this->grupaLabel) {
            $message .= ' · Grupa: '.$this->grupaLabel;
        }
        $message .= ' · Dokument: '.$this->filename;

        return [
            'type' => 'odobrena_ponuda_za_pravnika',
            'title' => 'Odobrena ponuda na projektu '.$this->projectName,
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'project_id' => $this->projectId,
            'project_name' => $this->projectName,
            'ponuda_dokument_id' => $this->documentId,
        ];
    }
}
