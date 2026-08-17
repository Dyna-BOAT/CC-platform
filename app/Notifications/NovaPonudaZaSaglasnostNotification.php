<?php

namespace App\Notifications;

use App\Models\PonudaDokument;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NovaPonudaZaSaglasnostNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $documentId,
        private readonly int $tenderId,
        private readonly string $filename,
        private readonly ?string $partnerName,
    ) {}

    public static function forDocument(PonudaDokument $document): self
    {
        return new self(
            documentId: (int) $document->id,
            tenderId: (int) $document->tender_id,
            filename: (string) ($document->filename ?: 'Dokument ponude'),
            partnerName: $document->poslovni_partner_name,
        );
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $url = route('analiza.ponuda', [
            'tender' => $this->tenderId,
            'anotiraj_dokument' => $this->documentId,
        ]);

        $message = 'Dokument: '.$this->filename;
        if ($this->partnerName) {
            $message .= ' · Ponudilac: '.$this->partnerName;
        }
        $message .= ' · Kliknite da anotirate dokument i date saglasnost.';

        return [
            'type' => 'nova_ponuda_za_saglasnost',
            'title' => 'Nova ponuda — Anotiraj dokument',
            'message' => $message,
            'url' => $url,
            'href' => $url,
            'action_label' => 'Anotiraj dokument',
            'tender_id' => $this->tenderId,
            'ponuda_dokument_id' => $this->documentId,
        ];
    }
}
