<?php

namespace App\Notifications;

use App\Models\Tender;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TenderSubmissionDeadlineNotification extends Notification
{
    use Queueable;

    public function __construct(public Tender $tender)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $rok = $this->tender->rok_za_predaju
            ? Carbon::parse($this->tender->rok_za_predaju)->format('d.m.Y.')
            : '-';

        $daysLeft = $this->tender->rok_za_predaju
            ? (int) round(Carbon::today()->diffInDays(Carbon::parse($this->tender->rok_za_predaju)->startOfDay(), false))
            : null;

        $daysLabel = match (true) {
            $daysLeft === null => '',
            $daysLeft === 0 => ' (rok je danas)',
            $daysLeft === 1 => ' (preostao 1 dan)',
            default => " (preostalo {$daysLeft} dana)",
        };

        return [
            'title' => 'Rok za predaju tendera',
            'project' => $this->tender->name ?? 'Nepoznat tender',
            'message' => sprintf(
                'Tender „%s“: rok za predaju / podnošenje je %s%s.',
                $this->tender->name ?? '-',
                $rok,
                $daysLabel
            ),
            'opis' => sprintf(
                'Tender „%s“: rok za predaju / podnošenje je %s%s.',
                $this->tender->name ?? '-',
                $rok,
                $daysLabel
            ),
            'href' => '/tenders/'.$this->tender->id,
            'url' => '/tenders/'.$this->tender->id,
            'tender_id' => $this->tender->id,
            'rok_za_predaju' => optional($this->tender->rok_za_predaju)?->toDateTimeString(),
        ];
    }
}
