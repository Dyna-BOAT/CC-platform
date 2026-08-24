<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OdobrenaPonudaZaPredmerNotification extends Notification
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
        $message = 'Projekat: '.$this->projectName;
        if ($this->partnerName) {
            $message .= ' · Ponudilac: '.$this->partnerName;
        }
        if ($this->grupaLabel) {
            $message .= ' · Grupa: '.$this->grupaLabel;
        }
        $message .= ' · Dokument: '.$this->filename;
        $message .= ' · Ponuda je odobrena — otvori predmer i postavi kategorije.';

        return [
            'type' => 'odobrena_ponuda_za_predmer',
            'title' => 'Odobrena ponuda — predmer → kategorije',
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori predmer → kategorije',
            'project_id' => $this->projectId,
            'project_name' => $this->projectName,
            'ponuda_dokument_id' => $this->documentId,
        ];
    }
}
