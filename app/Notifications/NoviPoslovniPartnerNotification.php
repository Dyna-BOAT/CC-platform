<?php

namespace App\Notifications;

use App\Models\PoslovniPartner;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NoviPoslovniPartnerNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $partnerId,
        private readonly string $partnerName,
        private readonly ?string $createdByName,
        private readonly string $url,
    ) {}

    public static function forPartner(PoslovniPartner $partner, ?string $createdByName = null): self
    {
        return new self(
            partnerId: (int) $partner->id,
            partnerName: (string) ($partner->naziv ?: 'Poslovni partner'),
            createdByName: $createdByName,
            url: route('poslovni-partner.panel', $partner),
        );
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $message = 'Dodat je novi poslovni partner: '.$this->partnerName.'.';
        if ($this->createdByName) {
            $message .= ' Uneo: '.$this->createdByName.'.';
        }

        return [
            'type' => 'novi_poslovni_partner',
            'title' => 'Novi kooperant: '.$this->partnerName,
            'message' => $message,
            'url' => $this->url,
            'href' => $this->url,
            'action_label' => 'Otvori partnera',
            'poslovni_partner_id' => $this->partnerId,
            'partner_name' => $this->partnerName,
        ];
    }
}
